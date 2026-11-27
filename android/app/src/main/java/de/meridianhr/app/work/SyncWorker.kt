package de.meridianhr.app.work

import android.content.Context
import androidx.work.Constraints
import androidx.work.CoroutineWorker
import androidx.work.ExistingPeriodicWorkPolicy
import androidx.work.ExistingWorkPolicy
import androidx.work.NetworkType
import androidx.work.OneTimeWorkRequestBuilder
import androidx.work.PeriodicWorkRequestBuilder
import androidx.work.WorkManager
import androidx.work.WorkerParameters
import de.meridianhr.app.R
import de.meridianhr.app.data.ApiException
import de.meridianhr.app.data.AppGraph
import de.meridianhr.app.data.OfflineException
import de.meridianhr.app.push.Notifications
import de.meridianhr.app.widget.ClockWidget
import java.util.concurrent.TimeUnit

/**
 * Hintergrund-Abgleich: offline erfasste Stempelungen senden, Widget aktualisieren und –
 * falls kein Push eingerichtet ist – neue Benachrichtigungen abholen (alle ~15 Minuten).
 */
class SyncWorker(context: Context, params: WorkerParameters) : CoroutineWorker(context, params) {

    override suspend fun doWork(): Result {
        AppGraph.init(applicationContext)
        val prefs = AppGraph.prefs
        if (!prefs.signedIn) return Result.success()
        return try {
            val sync = AppGraph.clock.sync()
            sync.rejected.forEachIndexed { i, msg ->
                Notifications.show(applicationContext, 9000 + i, applicationContext.getString(R.string.sync_rejected_title), msg)
            }
            if (!sync.stillOffline) {
                runCatching { AppGraph.clock.refresh() }
                pollNotifications()
            }
            ClockWidget.updateAll(applicationContext)
            if (sync.stillOffline) Result.retry() else Result.success()
        } catch (e: OfflineException) {
            Result.retry()
        } catch (e: ApiException) {
            Result.success()
        }
    }

    /** Ohne Push: neue Benachrichtigungen als lokale Mitteilung zeigen. */
    private suspend fun pollNotifications() {
        val prefs = AppGraph.prefs
        if (prefs.pushTokenSent != null) return
        val last = prefs.lastNotificationId
        val res = AppGraph.api().get("/notifications?after=$last")
        val items = res.getJSONArray("items")
        var max = last
        for (i in 0 until items.length()) {
            val n = items.getJSONObject(i)
            val id = n.getInt("id")
            if (id > max) max = id
            if (last > 0 && !n.getBoolean("read") && i < 3) {
                Notifications.show(applicationContext, id, n.getString("title"), n.optString("body"), n.optString("link"))
            }
        }
        prefs.lastNotificationId = max
    }

    companion object {
        private val network = Constraints.Builder().setRequiredNetworkType(NetworkType.CONNECTED).build()

        fun schedulePeriodic(context: Context) {
            WorkManager.getInstance(context).enqueueUniquePeriodicWork(
                "meridian-sync", ExistingPeriodicWorkPolicy.KEEP,
                PeriodicWorkRequestBuilder<SyncWorker>(15, TimeUnit.MINUTES).setConstraints(network).build()
            )
        }

        /** Sobald wieder Netz da ist, Warteschlange senden. */
        fun syncSoon(context: Context) {
            WorkManager.getInstance(context).enqueueUniqueWork(
                "meridian-sync-now", ExistingWorkPolicy.REPLACE,
                OneTimeWorkRequestBuilder<SyncWorker>().setConstraints(network).build()
            )
        }

        fun cancel(context: Context) {
            WorkManager.getInstance(context).cancelAllWork()
        }
    }
}
