package de.meridianhr.app.data

import org.json.JSONArray
import org.json.JSONObject
import java.time.Instant
import java.util.UUID

/**
 * Stempeluhr mit Offline-Warteschlange.
 *
 * Jede Stempelung bekommt eine eindeutige client_ref und den Zeitpunkt des Tippens. Ohne Verbindung
 * wird sie gespeichert und später in der richtigen Reihenfolge gesendet; der Server verbucht jede
 * client_ref nur einmal und akzeptiert Nachträge bis zu 48 Stunden.
 */
class ClockRepository(
    private val prefs: ClockStore,
    private val api: () -> ApiClient,
    private val now: () -> Instant = { Instant.now() },
) {
    /** Ergebnis einer Aktion: neuer Status und ob sie nur lokal gespeichert wurde. */
    data class Result(val state: JSONObject, val queued: Boolean)

    /** Eine Nachricht je Stempelung, die der Server beim Nachtragen abgelehnt hat. */
    data class SyncResult(val sent: Int, val rejected: List<String>, val stillOffline: Boolean)

    val cachedStatus: String get() = prefs.clockCache?.optString("status", "out") ?: "out"
    val pending: Int get() = prefs.offlineQueue.length()

    suspend fun refresh(): JSONObject {
        val s = api().get("/clock")
        prefs.clockCache = s
        return s
    }

    /** Widget/Schnelltaste: ein- oder ausstempeln je nach letztem Stand. */
    suspend fun toggle(): Result = act(if (cachedStatus == "out") "in" else "out", prefs.lastPlace)

    suspend fun act(action: String, place: String? = null, locationId: Int? = null): Result {
        val event = JSONObject()
            .put("action", action)
            .put("client_ref", UUID.randomUUID().toString())
            .put("at", now().toString())
        if (place != null) event.put("place", place).also { if (action == "in") prefs.lastPlace = place }
        if (locationId != null) event.put("location_id", locationId)

        // Ältere Stempelungen warten noch: hinten anstellen, damit die Reihenfolge stimmt
        if (pending > 0) {
            sync()
            if (pending > 0) return enqueue(event)
        }
        return try {
            val s = api().post("/clock", event)
            prefs.clockCache = s
            Result(s, queued = false)
        } catch (e: OfflineException) {
            enqueue(event)
        }
    }

    private fun enqueue(event: JSONObject): Result {
        if (event.optString("action") == "break") {
            throw ApiException(0, "offline_break", "Pausen lassen sich nur mit Verbindung buchen.")
        }
        val q = prefs.offlineQueue
        q.put(event)
        prefs.offlineQueue = q
        // Anzeige sofort anpassen, Server-Stand folgt beim Abgleich
        val cache = prefs.clockCache ?: JSONObject()
        val inNow = event.getString("action") == "in"
        cache.put("status", if (inNow) "in" else "out")
        cache.put("since", if (inNow) event.getString("at") else JSONObject.NULL)
        cache.put("offline_pending", q.length())
        prefs.clockCache = cache
        return Result(cache, queued = true)
    }

    /** Warteschlange senden. Abgelehnte Einträge (z. B. zu alt) werden verworfen und gemeldet. */
    suspend fun sync(): SyncResult {
        val q = prefs.offlineQueue
        val rejected = mutableListOf<String>()
        var sent = 0
        val rest = JSONArray()
        var offline = false
        for (i in 0 until q.length()) {
            val ev = q.getJSONObject(i)
            if (offline) {
                rest.put(ev); continue
            }
            try {
                prefs.clockCache = api().post("/clock", ev)
                sent++
            } catch (e: OfflineException) {
                offline = true
                rest.put(ev)
            } catch (e: ApiException) {
                if (e.status == 401 || e.status == 503 || e.status >= 500) {
                    offline = true // später erneut versuchen
                    rest.put(ev)
                } else {
                    rejected += e.message ?: e.code
                }
            }
        }
        prefs.offlineQueue = rest
        if (!offline && (sent > 0 || rejected.isNotEmpty())) {
            runCatching { refresh() }
        }
        return SyncResult(sent, rejected, offline)
    }
}
