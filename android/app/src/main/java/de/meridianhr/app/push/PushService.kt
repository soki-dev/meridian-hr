package de.meridianhr.app.push

import com.google.firebase.messaging.FirebaseMessagingService
import com.google.firebase.messaging.RemoteMessage
import de.meridianhr.app.data.AppGraph
import de.meridianhr.app.widget.ClockWidget

/** Empfängt Push-Nachrichten. Im Hintergrund zeigt Android sie selbst an, im Vordergrund wir. */
class PushService : FirebaseMessagingService() {
    override fun onNewToken(token: String) {
        AppGraph.init(applicationContext)
        PushManager.sendToken(token, force = true)
    }

    override fun onMessageReceived(message: RemoteMessage) {
        AppGraph.init(applicationContext)
        val n = message.notification ?: return
        Notifications.show(applicationContext, (System.currentTimeMillis() % Int.MAX_VALUE).toInt(), n.title ?: "Meridian HR", n.body, message.data["link"])
        ClockWidget.updateAll(applicationContext)
    }
}
