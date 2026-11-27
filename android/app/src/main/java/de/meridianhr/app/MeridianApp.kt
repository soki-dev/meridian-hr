package de.meridianhr.app

import android.app.Application
import de.meridianhr.app.data.AppGraph
import de.meridianhr.app.push.Notifications
import de.meridianhr.app.push.PushManager
import de.meridianhr.app.work.SyncWorker

class MeridianApp : Application() {
    override fun onCreate() {
        super.onCreate()
        AppGraph.init(this)
        Notifications.createChannel(this)
        // Firebase vor allem anderen starten, damit eingehende Push-Nachrichten zugestellt werden
        PushManager.start(this)
        if (AppGraph.prefs.signedIn) SyncWorker.schedulePeriodic(this)
    }
}
