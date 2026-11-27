package de.meridianhr.app.ui

import android.Manifest
import android.content.Intent
import android.os.Build
import android.os.Bundle
import androidx.activity.ComponentActivity
import androidx.activity.compose.setContent
import androidx.activity.enableEdgeToEdge
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.runtime.CompositionLocalProvider
import androidx.compose.runtime.remember
import de.meridianhr.app.data.AppGraph
import de.meridianhr.app.push.Notifications
import de.meridianhr.app.push.PushManager
import de.meridianhr.app.work.SyncWorker

class MainActivity : ComponentActivity() {
    private lateinit var session: Session

    private val askNotifications = registerForActivityResult(ActivityResultContracts.RequestPermission()) { granted ->
        if (granted) PushManager.register(this)
    }

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        enableEdgeToEdge()
        AppGraph.init(applicationContext)
        session = Session(applicationContext)
        session.pendingLink = intent.getStringExtra(EXTRA_LINK)
        setContent {
            MeridianTheme {
                CompositionLocalProvider(LocalSession provides remember { session }) {
                    App(onSignedIn = ::afterSignIn)
                }
            }
        }
        if (AppGraph.prefs.signedIn) {
            PushManager.register(this)
            SyncWorker.syncSoon(this)
        }
    }

    override fun onNewIntent(intent: Intent) {
        super.onNewIntent(intent)
        intent.getStringExtra(EXTRA_LINK)?.let { session.pendingLink = it }
    }

    private fun afterSignIn() {
        if (Build.VERSION.SDK_INT >= 33 && !Notifications.allowed(this)) {
            askNotifications.launch(Manifest.permission.POST_NOTIFICATIONS)
        }
    }

    companion object {
        const val EXTRA_LINK = "link"
    }
}
