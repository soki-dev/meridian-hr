package de.meridianhr.app.ui

import android.content.Context
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.setValue
import androidx.compose.runtime.staticCompositionLocalOf
import de.meridianhr.app.data.AppGraph
import de.meridianhr.app.push.PushManager
import de.meridianhr.app.widget.ClockWidget
import de.meridianhr.app.work.SyncWorker
import kotlinx.coroutines.CoroutineScope
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.SupervisorJob
import kotlinx.coroutines.launch
import org.json.JSONObject

/** Anmeldezustand der App (Server eingerichtet? angemeldet? wer?). */
class Session(private val context: Context) {
    private val prefs = AppGraph.prefs

    var server by mutableStateOf(prefs.serverUrl)
        private set
    var signedIn by mutableStateOf(prefs.signedIn)
        private set
    /** Benutzerinfo vom Server (Name, Rolle, Module, Freigabe-Recht). */
    var me by mutableStateOf<JSONObject?>(null)
    var notice by mutableStateOf<String?>(null)
    /** Zielbereich aus einer Benachrichtigung (Link wie „/absences“). */
    var pendingLink by mutableStateOf<String?>(null)

    fun serverChosen(url: String, company: String, push: JSONObject?) {
        prefs.serverUrl = url
        prefs.companyName = company
        prefs.pushConfig = push
        server = url
    }

    fun resetServer() {
        prefs.serverUrl = null
        server = null
    }

    fun loggedIn(token: String, user: JSONObject) {
        prefs.token = token
        prefs.pushConfig = user.optJSONObject("push")
        me = user
        signedIn = true
        notice = null
        PushManager.register(context)
        SyncWorker.schedulePeriodic(context)
        CoroutineScope(Dispatchers.IO).launch {
            runCatching { AppGraph.clock.refresh() }
            ClockWidget.updateAll(context)
        }
    }

    fun signOut(serverCall: Boolean = true) {
        val api = if (serverCall && prefs.token != null) AppGraph.api() else null
        CoroutineScope(SupervisorJob() + Dispatchers.IO).launch {
            api?.let { runCatching { it.post("/auth/logout") } }
        }
        PushManager.unregister(context)
        SyncWorker.cancel(context)
        prefs.signOut()
        me = null
        signedIn = false
        ClockWidget.updateAll(context)
    }

    /** Token abgelaufen oder auf dem Server abgemeldet. */
    fun unauthorized() {
        signOut(serverCall = false)
        notice = context.getString(de.meridianhr.app.R.string.session_expired)
    }
}

val LocalSession = staticCompositionLocalOf<Session> { error("Keine Session") }
