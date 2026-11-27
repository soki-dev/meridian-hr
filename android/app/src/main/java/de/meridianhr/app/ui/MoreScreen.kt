package de.meridianhr.app.ui

import android.content.Intent
import android.net.Uri
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.outlined.Logout
import androidx.compose.material.icons.automirrored.outlined.OpenInNew
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import de.meridianhr.app.BuildConfig
import de.meridianhr.app.R
import de.meridianhr.app.data.AppGraph
import de.meridianhr.app.push.Notifications
import kotlinx.coroutines.launch
import org.json.JSONObject

/** Benachrichtigungen, Konto, Abmelden. */
@Composable
fun MoreScreen(modifier: Modifier) {
    val session = LocalSession.current
    val context = LocalContext.current
    val scope = rememberCoroutineScope()
    val state = rememberLoad("/notifications") { AppGraph.api().get("/notifications") }
    val me = session.me
    LazyColumn(modifier.fillMaxSize(), contentPadding = PaddingValues(16.dp), verticalArrangement = Arrangement.spacedBy(12.dp)) {
        item {
            Panel {
                Text(me?.optString("name").orEmpty(), style = MaterialTheme.typography.titleMedium)
                Text(listOfNotNull(me?.str("role_label"), me?.str("email")).joinToString(" · "), color = MaterialTheme.colorScheme.onSurfaceVariant)
                Text(AppGraph.prefs.serverUrl.orEmpty(), style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
                if (me?.optJSONObject("push") == null) {
                    Text(stringResource(R.string.more_no_push), style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
                } else if (!Notifications.allowed(context)) {
                    Text(stringResource(R.string.more_notifications_off), style = MaterialTheme.typography.bodySmall, color = Brand.Amber)
                }
                Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                    OutlinedButton(onClick = {
                        context.startActivity(Intent(Intent.ACTION_VIEW, Uri.parse(AppGraph.prefs.serverUrl + "/account")))
                    }) { Icon(Icons.AutoMirrored.Outlined.OpenInNew, null); Text(" " + stringResource(R.string.more_web)) }
                    OutlinedButton(onClick = { session.signOut() }) { Icon(Icons.AutoMirrored.Outlined.Logout, null); Text(" " + stringResource(R.string.more_sign_out)) }
                }
            }
        }
        item {
            Row(verticalAlignment = Alignment.CenterVertically) {
                Text(stringResource(R.string.more_notifications), style = MaterialTheme.typography.titleMedium, modifier = Modifier.weight(1f))
                if ((state.data?.optInt("unread") ?: 0) > 0) TextButton(onClick = {
                    scope.launch { runCatching { AppGraph.api().post("/notifications/read", JSONObject().put("all", true)) }; state.reload() }
                }) { Text(stringResource(R.string.more_mark_read)) }
            }
        }
        val items = state.data?.getJSONArray("items")?.objects()
        when {
            items == null && state.error != null -> item { ErrorBox(state.error, state.reload) }
            items == null -> item { EmptyHint("…") }
            items.isEmpty() -> item { EmptyHint(stringResource(R.string.more_no_notifications)) }
            else -> items(items, key = { it.getInt("id") }) { n ->
                Panel {
                    Text(n.getString("title"), style = MaterialTheme.typography.titleMedium,
                        fontWeight = if (n.optBoolean("read")) FontWeight.Normal else FontWeight.Bold)
                    n.str("body")?.let { Text(it, color = MaterialTheme.colorScheme.onSurfaceVariant) }
                    n.str("created_at")?.let { Text(Format.time(it) + " · " + Format.date(it.take(10)), style = MaterialTheme.typography.bodySmall,
                        color = MaterialTheme.colorScheme.onSurfaceVariant) }
                }
            }
        }
        item {
            Column(Modifier.fillMaxWidth(), horizontalAlignment = Alignment.CenterHorizontally) {
                Text("Meridian HR App ${BuildConfig.VERSION_NAME}", style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
            }
        }
    }
}
