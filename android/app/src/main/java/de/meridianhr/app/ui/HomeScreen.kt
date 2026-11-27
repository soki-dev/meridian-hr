package de.meridianhr.app.ui

import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.FlowRow
import androidx.compose.foundation.layout.ExperimentalLayoutApi
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.outlined.CloudOff
import androidx.compose.material.icons.outlined.Coffee
import androidx.compose.material.icons.outlined.Login
import androidx.compose.material.icons.outlined.Logout
import androidx.compose.material.icons.outlined.WarningAmber
import androidx.compose.material3.Button
import androidx.compose.material3.ButtonDefaults
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.FilterChip
import androidx.compose.material3.Icon
import androidx.compose.material3.LinearProgressIndicator
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableLongStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.unit.dp
import de.meridianhr.app.R
import de.meridianhr.app.data.ApiException
import de.meridianhr.app.data.AppGraph
import de.meridianhr.app.data.OfflineException
import de.meridianhr.app.widget.ClockWidget
import de.meridianhr.app.work.SyncWorker
import kotlinx.coroutines.delay
import kotlinx.coroutines.launch
import org.json.JSONObject
import java.time.Duration
import java.time.Instant

@Composable
fun HomeScreen(modifier: Modifier, onApprovals: (Int) -> Unit, openApprovals: () -> Unit, openAbsences: () -> Unit) {
    val session = LocalSession.current
    val state = rememberLoad("/home") {
        try {
            AppGraph.clock.sync()
            AppGraph.api().get("/home").also { res ->
                session.me = res.getJSONObject("me")
                res.optJSONObject("clock")?.let { AppGraph.prefs.clockCache = it }
                onApprovals(res.optInt("approvals"))
            }
        } catch (e: OfflineException) {
            // Ohne Netz: letzter bekannter Stand, Stempeln geht trotzdem
            JSONObject().put("offline", true).put("clock", AppGraph.prefs.clockCache ?: JSONObject().put("status", "out"))
        }
    }
    Column(modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(16.dp), verticalArrangement = Arrangement.spacedBy(12.dp)) {
        LoadBox(state) { home ->
            val me = home.optJSONObject("me") ?: session.me
            if (home.optBoolean("offline")) OfflineBanner()
            me?.str("first_name")?.let { Text(stringResource(R.string.home_hello, it), style = MaterialTheme.typography.headlineMedium) }
            val clock = home.optJSONObject("clock")
            if (clock != null) ClockPanel(clock, onChanged = state.reload)
            home.optJSONObject("vacation")?.let { VacationPanel(it, openAbsences) }
            val approvals = home.optInt("approvals")
            if (approvals > 0) {
                Panel {
                    Text(stringResource(R.string.home_approvals_title), style = MaterialTheme.typography.titleMedium)
                    Text(stringResource(R.string.home_approvals, approvals), color = MaterialTheme.colorScheme.onSurfaceVariant)
                    TextButton(onClick = openApprovals, contentPadding = ButtonDefaults.TextButtonContentPadding) { Text(stringResource(R.string.home_approvals_open)) }
                }
            }
            if (clock == null && !home.optBoolean("offline") && me?.optBoolean("has_employee") == false) {
                EmptyHint(stringResource(R.string.home_no_employee))
            }
        }
    }
}

@Composable
private fun OfflineBanner() {
    Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(8.dp)) {
        Icon(Icons.Outlined.CloudOff, null, tint = Brand.Amber)
        Text(stringResource(R.string.home_offline), color = Brand.Amber, style = MaterialTheme.typography.bodyMedium)
    }
}

@OptIn(ExperimentalLayoutApi::class)
@Composable
private fun ClockPanel(clock: JSONObject, onChanged: () -> Unit) {
    val context = LocalContext.current
    val scope = rememberCoroutineScope()
    var busy by remember { mutableStateOf(false) }
    var message by remember { mutableStateOf<String?>(null) }
    var place by remember { mutableStateOf(AppGraph.prefs.lastPlace) }
    var now by remember { mutableLongStateOf(System.currentTimeMillis()) }
    LaunchedEffect(Unit) { while (true) { delay(30_000); now = System.currentTimeMillis() } }

    val status = clock.optString("status", "out")
    val since = clock.str("since")
    val queuedText = stringResource(R.string.clock_queued)

    fun act(action: String) {
        busy = true
        message = null
        scope.launch {
            try {
                val r = AppGraph.clock.act(action, if (action == "in") place else null)
                if (r.queued) {
                    message = queuedText
                    SyncWorker.syncSoon(context)
                }
                ClockWidget.updateAll(context)
                onChanged()
            } catch (e: ApiException) {
                message = e.message
            } catch (e: Exception) {
                message = e.message
            }
            busy = false
        }
    }

    Panel {
        Row(verticalAlignment = Alignment.CenterVertically) {
            Dot(when (status) { "in" -> Brand.Green; "break" -> Brand.Amber; else -> MaterialTheme.colorScheme.outline })
            Spacer(Modifier.width(8.dp))
            Text(stringResource(when (status) { "in" -> R.string.clock_status_in; "break" -> R.string.clock_status_break; else -> R.string.clock_status_out }),
                style = MaterialTheme.typography.titleLarge, modifier = Modifier.weight(1f))
            if (since != null && status != "out") {
                val running = runCatching { Duration.between(Instant.parse(since), Instant.ofEpochMilli(now)).toMinutes().toInt() }.getOrDefault(0)
                Text(Format.minutes(maxOf(0, running)), style = MaterialTheme.typography.titleMedium, color = MaterialTheme.colorScheme.onSurfaceVariant)
            }
        }
        if (since != null && status != "out") {
            Text(stringResource(R.string.clock_since, Format.time(since)) + (clock.str("place_label")?.let { " · $it" } ?: ""),
                color = MaterialTheme.colorScheme.onSurfaceVariant)
        }
        val pending = clock.optInt("offline_pending", AppGraph.clock.pending)
        if (pending > 0) Text(stringResource(R.string.clock_pending, pending), color = Brand.Amber, style = MaterialTheme.typography.bodySmall)

        if (status == "out") {
            val places = clock.optJSONArray("places")?.objects().orEmpty().ifEmpty {
                listOf("office", "home", "client", "travel").map { JSONObject().put("key", it).put("label", it) }
            }
            Text(stringResource(R.string.clock_where), style = MaterialTheme.typography.labelLarge)
            FlowRow(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                places.forEach { p ->
                    val key = p.getString("key")
                    FilterChip(selected = place == key, onClick = { place = key }, label = { Text(p.getString("label")) })
                }
            }
            Button(onClick = { act("in") }, enabled = !busy, modifier = Modifier.fillMaxWidth().height(52.dp),
                colors = ButtonDefaults.buttonColors(containerColor = Brand.Green, contentColor = androidx.compose.ui.graphics.Color.White)) {
                if (busy) CircularProgressIndicator(Modifier.size(20.dp), strokeWidth = 2.dp) else {
                    Icon(Icons.Outlined.Login, null); Spacer(Modifier.width(8.dp)); Text(stringResource(R.string.clock_in))
                }
            }
        } else {
            Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                OutlinedButton(onClick = { act("break") }, enabled = !busy, modifier = Modifier.weight(1f).height(52.dp)) {
                    Icon(Icons.Outlined.Coffee, null); Spacer(Modifier.width(6.dp))
                    Text(stringResource(if (status == "break") R.string.clock_break_end else R.string.clock_break))
                }
                Button(onClick = { act("out") }, enabled = !busy, modifier = Modifier.weight(1f).height(52.dp),
                    colors = ButtonDefaults.buttonColors(containerColor = Brand.Red, contentColor = androidx.compose.ui.graphics.Color.White)) {
                    if (busy) CircularProgressIndicator(Modifier.size(20.dp), strokeWidth = 2.dp) else {
                        Icon(Icons.Outlined.Logout, null); Spacer(Modifier.width(6.dp)); Text(stringResource(R.string.clock_out))
                    }
                }
            }
        }
        message?.let { Text(it, color = MaterialTheme.colorScheme.onSurfaceVariant, style = MaterialTheme.typography.bodySmall) }

        if (clock.has("today_minutes")) {
            Spacer(Modifier.height(4.dp))
            LabelValue(stringResource(R.string.clock_today), Format.minutes(clock.optInt("today_minutes")))
            val week = clock.optInt("week_minutes")
            val target = clock.optInt("week_target_minutes").coerceAtLeast(1)
            LabelValue(stringResource(R.string.clock_week), Format.minutes(week) + " / " + Format.minutes(target))
            LinearProgressIndicator(progress = { (week.toFloat() / target).coerceIn(0f, 1f) }, modifier = Modifier.fillMaxWidth())
        }
        clock.optJSONArray("warnings")?.let { w ->
            for (i in 0 until w.length()) {
                Row(horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                    Icon(Icons.Outlined.WarningAmber, null, tint = Brand.Amber, modifier = Modifier.size(18.dp))
                    Text(w.getString(i), style = MaterialTheme.typography.bodySmall)
                }
            }
        }
    }
}

@Composable
private fun VacationPanel(v: JSONObject, openAbsences: () -> Unit) {
    Panel {
        Text(stringResource(R.string.vacation_title), style = MaterialTheme.typography.titleMedium)
        Row(horizontalArrangement = Arrangement.spacedBy(24.dp)) {
            Stat(Format.days(v.optDouble("remaining")), stringResource(R.string.vacation_remaining))
            Stat(Format.days(v.optDouble("approved")), stringResource(R.string.vacation_approved))
            Stat(Format.days(v.optDouble("pending")), stringResource(R.string.vacation_pending))
        }
        TextButton(onClick = openAbsences, contentPadding = ButtonDefaults.TextButtonContentPadding) { Text(stringResource(R.string.vacation_request)) }
    }
}

@Composable
private fun Stat(value: String, label: String) {
    Column {
        Text(value, style = MaterialTheme.typography.headlineMedium)
        Text(label, style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
    }
}
