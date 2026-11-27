package de.meridianhr.app.ui

import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.Button
import androidx.compose.material3.ButtonDefaults
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Modifier
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.unit.dp
import de.meridianhr.app.R
import de.meridianhr.app.data.ApiException
import de.meridianhr.app.data.AppGraph
import de.meridianhr.app.data.OfflineException
import kotlinx.coroutines.launch
import org.json.JSONObject

/** Ein offener Antrag, egal welcher Art – für eine gemeinsame Liste. */
private data class Request(val kind: String, val id: Int, val who: String, val title: String, val detail: String, val extra: String?)

@Composable
fun ApprovalsScreen(modifier: Modifier, onCount: (Int) -> Unit) {
    val state = rememberLoad("/approvals") { AppGraph.api().get("/approvals") }
    val scope = rememberCoroutineScope()
    var decide by remember { mutableStateOf<Pair<Request, Boolean>?>(null) }
    var error by remember { mutableStateOf<String?>(null) }
    val offline = stringResource(R.string.error_offline)
    LaunchedEffect(state.data) { state.data?.let { onCount(it.optInt("count")) } }

    val labels = mapOf(
        "absence" to stringResource(R.string.approvals_absence), "expense" to stringResource(R.string.approvals_expense),
        "trip" to stringResource(R.string.approvals_trip), "correction" to stringResource(R.string.approvals_correction),
    )
    val conflictsLabel = stringResource(R.string.approvals_conflicts)
    val daysLabel = stringResource(R.string.absences_days)
    val oneDay = stringResource(R.string.absences_one_day)
    val oneReceipt = stringResource(R.string.approvals_receipt_one)
    val receiptsLabel = stringResource(R.string.approvals_receipts)
    val previousLabel = stringResource(R.string.approvals_previous)

    LoadBox(state) { data ->
        val requests = buildList {
            data.getJSONArray("absences").objects().forEach { a ->
                val conflicts = a.optJSONArray("conflicts")?.let { c -> (0 until c.length()).map { c.getString(it) } }.orEmpty()
                add(Request("absence", a.getInt("id"), a.getString("who"), a.getString("type"),
                    Format.period(a.getString("start"), a.getString("end")) + " · " + (if (a.optDouble("days") == 1.0) oneDay else daysLabel.format(Format.days(a.optDouble("days")))),
                    listOfNotNull(a.str("note"), conflicts.takeIf { it.isNotEmpty() }?.let { conflictsLabel + " " + it.joinToString(", ") }).joinToString("\n").ifEmpty { null }))
            }
            data.getJSONArray("expenses").objects().forEach { r ->
                add(Request("expense", r.getInt("id"), r.getString("who"), r.getString("title"), Format.money(r.optDouble("total")) + " · " + (if (r.optInt("items") == 1) oneReceipt else receiptsLabel.format(r.optInt("items"))), null))
            }
            data.getJSONArray("trips").objects().forEach { t ->
                add(Request("trip", t.getInt("id"), t.getString("who"), t.getString("destination"), Format.period(t.getString("start"), t.getString("end")), t.str("purpose")))
            }
            data.getJSONArray("corrections").objects().forEach { c ->
                add(Request("correction", c.getInt("id"), c.getString("who"), Format.date(c.getString("date")) + " · " + c.getString("requested"),
                    c.str("previous")?.let { previousLabel.format(it) } ?: "", c.str("reason")))
            }
        }
        LazyColumn(Modifier.fillMaxSize().then(modifier), contentPadding = PaddingValues(16.dp), verticalArrangement = Arrangement.spacedBy(12.dp)) {
            error?.let { item { Text(it, color = MaterialTheme.colorScheme.error) } }
            if (requests.isEmpty()) item { EmptyHint(stringResource(R.string.approvals_empty)) }
            items(requests, key = { it.kind + it.id }) { r ->
                Panel {
                    Text(labels.getValue(r.kind) + " · " + r.who, style = MaterialTheme.typography.labelLarge, color = MaterialTheme.colorScheme.primary)
                    Text(r.title, style = MaterialTheme.typography.titleMedium)
                    if (r.detail.isNotEmpty()) Text(r.detail, color = MaterialTheme.colorScheme.onSurfaceVariant)
                    r.extra?.let { Text(it, style = MaterialTheme.typography.bodySmall) }
                    Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                        OutlinedButton(onClick = { decide = r to false }, modifier = Modifier.weight(1f)) { Text(stringResource(R.string.approvals_reject)) }
                        Button(onClick = { decide = r to true }, modifier = Modifier.weight(1f),
                            colors = ButtonDefaults.buttonColors(containerColor = Brand.Green, contentColor = androidx.compose.ui.graphics.Color.White)) { Text(stringResource(R.string.approvals_approve)) }
                    }
                }
            }
        }
    }

    decide?.let { (r, approve) ->
        var note by remember(r) { mutableStateOf("") }
        AlertDialog(
            onDismissRequest = { decide = null },
            title = { Text(stringResource(if (approve) R.string.approvals_approve_q else R.string.approvals_reject_q)) },
            text = {
                if (r.kind != "correction") OutlinedTextField(note, { note = it.take(255) }, label = { Text(stringResource(R.string.approvals_note)) }, modifier = Modifier.fillMaxWidth())
                else Text(r.who + " · " + r.title)
            },
            confirmButton = {
                Button(onClick = {
                    decide = null
                    scope.launch {
                        error = try {
                            AppGraph.api().post("/approvals/${r.kind}/${r.id}", JSONObject().put("decision", if (approve) "approve" else "reject").put("note", note))
                            state.reload(); null
                        } catch (e: ApiException) { e.message } catch (e: OfflineException) { offline }
                    }
                }) { Text(stringResource(if (approve) R.string.approvals_approve else R.string.approvals_reject)) }
            },
            dismissButton = { TextButton(onClick = { decide = null }) { Text(stringResource(R.string.cancel)) } },
        )
    }
}
