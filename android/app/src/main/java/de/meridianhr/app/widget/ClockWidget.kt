package de.meridianhr.app.widget

import android.app.PendingIntent
import android.appwidget.AppWidgetManager
import android.appwidget.AppWidgetProvider
import android.content.ComponentName
import android.content.Context
import android.content.Intent
import android.view.View
import android.widget.RemoteViews
import de.meridianhr.app.R
import de.meridianhr.app.data.ApiException
import de.meridianhr.app.data.AppGraph
import de.meridianhr.app.ui.MainActivity
import de.meridianhr.app.ui.Format
import de.meridianhr.app.work.SyncWorker
import kotlinx.coroutines.CoroutineScope
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.launch

/** Startbildschirm-Widget: Status und Ein-/Ausstempeln mit einem Tipp – auch ohne Netz. */
class ClockWidget : AppWidgetProvider() {

    override fun onUpdate(context: Context, manager: AppWidgetManager, ids: IntArray) {
        AppGraph.init(context)
        ids.forEach { manager.updateAppWidget(it, views(context, null)) }
    }

    override fun onReceive(context: Context, intent: Intent) {
        super.onReceive(context, intent)
        if (intent.action != ACTION_TOGGLE) return
        AppGraph.init(context)
        if (!AppGraph.prefs.signedIn) {
            context.startActivity(Intent(context, MainActivity::class.java).addFlags(Intent.FLAG_ACTIVITY_NEW_TASK))
            return
        }
        val pending = goAsync()
        render(context, context.getString(R.string.widget_working))
        CoroutineScope(Dispatchers.IO).launch {
            var message: String? = null
            try {
                val r = AppGraph.clock.toggle()
                if (r.queued) {
                    message = context.getString(R.string.widget_queued)
                    SyncWorker.syncSoon(context)
                }
            } catch (e: ApiException) {
                message = e.message
            } catch (e: Exception) {
                message = context.getString(R.string.error_generic)
            } finally {
                render(context, message)
                pending.finish()
            }
        }
    }

    companion object {
        const val ACTION_TOGGLE = "de.meridianhr.app.widget.TOGGLE"

        fun updateAll(context: Context) {
            AppGraph.init(context)
            render(context, null)
        }

        private fun render(context: Context, message: String?) {
            val manager = AppWidgetManager.getInstance(context)
            val ids = manager.getAppWidgetIds(ComponentName(context, ClockWidget::class.java))
            if (ids.isNotEmpty()) manager.updateAppWidget(ids, views(context, message))
        }

        private fun views(context: Context, message: String?): RemoteViews {
            val prefs = AppGraph.prefs
            val v = RemoteViews(context.packageName, R.layout.widget_clock)
            val cache = prefs.clockCache
            val status = cache?.optString("status", "out") ?: "out"
            if (!prefs.signedIn) {
                v.setTextViewText(R.id.widget_status, context.getString(R.string.widget_signed_out))
                v.setViewVisibility(R.id.widget_since, View.GONE)
                v.setTextViewText(R.id.widget_button, context.getString(R.string.widget_open))
            } else {
                v.setTextViewText(R.id.widget_status, context.getString(
                    when (status) { "in" -> R.string.clock_status_in; "break" -> R.string.clock_status_break; else -> R.string.clock_status_out }))
                val since = cache?.optString("since")?.takeIf { it.isNotEmpty() && it != "null" && status != "out" }
                val sub = message ?: since?.let { context.getString(R.string.clock_since, Format.time(it)) }
                    ?: if (prefs.offlineQueue.length() > 0) context.getString(R.string.widget_queued) else null
                v.setTextViewText(R.id.widget_since, sub ?: "")
                v.setViewVisibility(R.id.widget_since, if (sub == null) View.GONE else View.VISIBLE)
                v.setTextViewText(R.id.widget_button, context.getString(if (status == "out") R.string.clock_in else R.string.clock_out))
                v.setInt(R.id.widget_button, "setBackgroundResource", if (status == "out") R.drawable.widget_button_in else R.drawable.widget_button_out)
            }
            val toggle = Intent(context, ClockWidget::class.java).setAction(ACTION_TOGGLE)
            v.setOnClickPendingIntent(R.id.widget_button,
                PendingIntent.getBroadcast(context, 1, toggle, PendingIntent.FLAG_UPDATE_CURRENT or PendingIntent.FLAG_IMMUTABLE))
            v.setOnClickPendingIntent(R.id.widget_root,
                PendingIntent.getActivity(context, 2, Intent(context, MainActivity::class.java), PendingIntent.FLAG_IMMUTABLE))
            return v
        }
    }
}
