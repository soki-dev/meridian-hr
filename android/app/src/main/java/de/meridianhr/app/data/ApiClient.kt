package de.meridianhr.app.data

import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.withContext
import okhttp3.MediaType.Companion.toMediaType
import okhttp3.OkHttpClient
import okhttp3.Request
import okhttp3.RequestBody.Companion.toRequestBody
import org.json.JSONObject
import java.io.IOException
import java.util.Locale
import java.util.concurrent.TimeUnit

/** Fehler vom Server (z. B. 422 mit Code „absence.overlap“ und verständlicher Meldung). */
class ApiException(val status: Int, val code: String, message: String) : Exception(message)

/** Keine Verbindung (Funkloch, Server nicht erreichbar) – Stempelungen gehen dann in die Warteschlange. */
class OfflineException(cause: Throwable) : IOException(cause.message, cause)

/**
 * Schlanker JSON-Client für /api/v1. Das Token geht als Authorization-Header und zusätzlich als
 * X-Meridian-Token mit, weil manche Hoster den Authorization-Header nicht an PHP weiterreichen.
 */
class ApiClient(
    private val baseUrl: String,
    private val token: () -> String?,
    private val http: OkHttpClient = defaultHttp,
) {
    suspend fun get(path: String): JSONObject = call("GET", path, null)
    suspend fun post(path: String, body: JSONObject = JSONObject()): JSONObject = call("POST", path, body)

    private suspend fun call(method: String, path: String, body: JSONObject?): JSONObject = withContext(Dispatchers.IO) {
        val req = Request.Builder()
            .url(baseUrl.trimEnd('/') + "/api/v1" + path)
            .header("Accept", "application/json")
            .header("Accept-Language", Locale.getDefault().language)
            .apply {
                token()?.let { header("Authorization", "Bearer $it"); header("X-Meridian-Token", it) }
                if (body != null) method(method, body.toString().toRequestBody(JSON)) else method(method, null)
            }
            .build()
        val resp = try {
            http.newCall(req).execute()
        } catch (e: IOException) {
            throw OfflineException(e)
        }
        resp.use {
            val text = it.body?.string().orEmpty()
            val json = runCatching { JSONObject(text) }.getOrNull()
            if (it.code == 503 && json == null) {
                throw ApiException(503, "maintenance", "Meridian HR wird gerade aktualisiert. Bitte gleich noch einmal versuchen.")
            }
            if (json == null) {
                throw ApiException(it.code, "not_meridian", "Unter dieser Adresse antwortet kein Meridian HR (HTTP ${it.code}).")
            }
            if (!it.isSuccessful) {
                throw ApiException(it.code, json.optString("error", "error"), json.optString("message", "Fehler ${it.code}"))
            }
            json
        }
    }

    companion object {
        private val JSON = "application/json; charset=utf-8".toMediaType()
        val defaultHttp: OkHttpClient = OkHttpClient.Builder()
            .connectTimeout(10, TimeUnit.SECONDS)
            .readTimeout(30, TimeUnit.SECONDS)
            .writeTimeout(60, TimeUnit.SECONDS)
            .build()

        /**
         * Eingabe wie „hr.firma.de“, „https://firma.de/hr/login“ → „https://firma.de/hr“.
         * http:// nur für lokale Tests (Emulator, Heimnetz), sonst wird https erzwungen.
         */
        fun normalizeUrl(input: String): String? {
            var s = input.trim().trimEnd('/')
            if (s.isEmpty() || s.contains(' ')) return null
            if (!s.startsWith("http://", true) && !s.startsWith("https://", true)) s = "https://$s"
            s = s.replace(Regex("(?i)/(login|install\\.php|index\\.php|public)(/.*)?$"), "")
            val host = Regex("^https?://([^/:]+)").find(s)?.groupValues?.get(1) ?: return null
            if (!host.contains('.') && host != "localhost") return null
            if (s.startsWith("http://", true) && !isLocal(host)) s = "https://" + s.substring(7)
            return s.trimEnd('/')
        }

        /** Nur diese Adressen dürfen unverschlüsselt sein (siehe network_security_config.xml). */
        private fun isLocal(host: String): Boolean = host == "localhost" || host == "10.0.2.2" || host == "127.0.0.1"
    }
}
