package de.meridianhr.app.push

import android.content.Context
import android.util.Log
import com.google.firebase.FirebaseApp
import com.google.firebase.FirebaseOptions
import com.google.firebase.messaging.FirebaseMessaging
import de.meridianhr.app.BuildConfig
import de.meridianhr.app.data.AppGraph
import kotlinx.coroutines.CoroutineScope
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.SupervisorJob
import kotlinx.coroutines.launch
import org.json.JSONObject

/**
 * Firebase wird mit der Konfiguration gestartet, die der eigene Meridian-Server liefert.
 * So braucht die APK keine eingebaute google-services.json und funktioniert mit jedem Server.
 */
object PushManager {
    private const val TAG = "MeridianPush"
    private val scope = CoroutineScope(SupervisorJob() + Dispatchers.IO)

    /** true, wenn Firebase läuft (Konfiguration vorhanden und gültig). */
    fun start(context: Context): Boolean {
        val cfg = AppGraph.prefs.pushConfig ?: return false
        return try {
            val existing = FirebaseApp.getApps(context).firstOrNull { it.name == FirebaseApp.DEFAULT_APP_NAME }
            if (existing == null) {
                FirebaseApp.initializeApp(context, options(cfg))
            } else if (existing.options.projectId != cfg.optString("project_id")) {
                // Server hat ein anderes Firebase-Projekt: beim nächsten App-Start neu initialisieren
                Log.i(TAG, "Firebase-Projekt geändert, Neustart der App nötig")
                return false
            }
            true
        } catch (e: Exception) {
            Log.w(TAG, "Firebase konnte nicht starten", e)
            false
        }
    }

    private fun options(cfg: JSONObject): FirebaseOptions = FirebaseOptions.Builder()
        .setApiKey(cfg.getString("api_key"))
        .setApplicationId(cfg.getString("app_id"))
        .setProjectId(cfg.getString("project_id"))
        .setGcmSenderId(cfg.getString("sender_id"))
        .build()

    /** Nach dem Anmelden bzw. App-Start: Gerät für Push beim Server registrieren. */
    fun register(context: Context) {
        if (!AppGraph.prefs.signedIn || !start(context)) return
        FirebaseMessaging.getInstance().token
            .addOnSuccessListener { sendToken(it) }
            .addOnFailureListener { Log.w(TAG, "Kein Push-Token", it) }
    }

    fun sendToken(token: String, force: Boolean = false) {
        val prefs = AppGraph.prefs
        if (!prefs.signedIn || (!force && prefs.pushTokenSent == token)) return
        scope.launch {
            runCatching {
                AppGraph.api().post("/device", JSONObject().put("push_token", token).put("app_version", BuildConfig.VERSION_NAME))
                prefs.pushTokenSent = token
            }.onFailure { Log.w(TAG, "Push-Token nicht übertragen", it) }
        }
    }

    /** Beim Abmelden: Token auf dem Gerät verwerfen, damit keine Nachrichten mehr ankommen. */
    fun unregister(context: Context) {
        if (FirebaseApp.getApps(context).isNotEmpty()) {
            runCatching { FirebaseMessaging.getInstance().deleteToken() }
        }
    }
}
