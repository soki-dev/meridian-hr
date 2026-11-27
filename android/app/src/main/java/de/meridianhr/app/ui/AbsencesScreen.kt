package de.meridianhr.app.ui

import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.outlined.Add
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.Button
import androidx.compose.material3.DatePickerDialog
import androidx.compose.material3.DateRangePicker
import androidx.compose.material3.DropdownMenuItem
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.ExposedDropdownMenuBox
import androidx.compose.material3.ExposedDropdownMenuDefaults
import androidx.compose.material3.ExtendedFloatingActionButton
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.MenuAnchorType
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Switch
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.material3.rememberDateRangePickerState
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.unit.dp
import de.meridianhr.app.R
import de.meridianhr.app.data.ApiException
import de.meridianhr.app.data.AppGraph
import de.meridianhr.app.data.OfflineException
import kotlinx.coroutines.launch
import org.json.JSONObject
import java.time.Instant
import java.time.LocalDate
import java.time.ZoneOffset

@Composable
fun AbsencesScreen(modifier: Modifier) {
    val state = rememberLoad("/absences") { AppGraph.api().get("/absences") }
    var form by remember { mutableStateOf(false) }
    val scope = rememberCoroutineScope()
    var error by remember { mutableStateOf<String?>(null) }

    Box(modifier.fillMaxSize()) {
        LoadBox(state) { data ->
            val items = data.getJSONArray("items").objects()
            LazyColumn(contentPadding = androidx.compose.foundation.layout.PaddingValues(16.dp, 16.dp, 16.dp, 96.dp),
                verticalArrangement = Arrangement.spacedBy(12.dp)) {
                item {
                    val b = data.getJSONObject("balance")
                    Panel {
                        Text(stringResource(R.string.vacation_title_year, data.optInt("year")), style = MaterialTheme.typography.titleMedium)
                        LabelValue(stringResource(R.string.vacation_entitlement), Format.days(b.optDouble("entitlement")))
                        LabelValue(stringResource(R.string.vacation_approved), Format.days(b.optDouble("approved")))
                        LabelValue(stringResource(R.string.vacation_pending), Format.days(b.optDouble("pending")))
                        LabelValue(stringResource(R.string.vacation_remaining), Format.days(b.optDouble("remaining")))
                    }
                }
                error?.let { item { Text(it, color = MaterialTheme.colorScheme.error) } }
                if (items.isEmpty()) item { EmptyHint(stringResource(R.string.absences_empty)) }
                items(items, key = { it.getInt("id") }) { a ->
                    Panel {
                        Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                            Dot(parseColor(a.str("color"), Brand.Blue))
                            Text(a.getString("type"), style = MaterialTheme.typography.titleMedium, modifier = Modifier.weight(1f))
                            StatusChip(a.getString("status"), a.getString("status_label"))
                        }
                        Text(Format.period(a.getString("start"), a.getString("end")) + " · " +
                            (if (a.optDouble("days") == 1.0) stringResource(R.string.absences_one_day) else stringResource(R.string.absences_days, Format.days(a.optDouble("days")))) +
                            (if (a.optBoolean("half_day")) " · " + stringResource(R.string.absences_half_day) else ""),
                            color = MaterialTheme.colorScheme.onSurfaceVariant)
                        a.str("note")?.let { Text(it, style = MaterialTheme.typography.bodySmall) }
                        a.str("decision_note")?.let { Text("„$it“", style = MaterialTheme.typography.bodySmall) }
                        if (a.optBoolean("can_cancel")) {
                            TextButton(onClick = {
                                scope.launch {
                                    error = try {
                                        AppGraph.api().post("/absences/${a.getInt("id")}/cancel"); state.reload(); null
                                    } catch (e: ApiException) { e.message } catch (e: OfflineException) { null }
                                }
                            }) { Text(stringResource(R.string.absences_cancel)) }
                        }
                    }
                }
            }
            if (form) AbsenceForm(data, onDismiss = { form = false }, onDone = { form = false; state.reload() })
        }
        if (state.data != null) {
            ExtendedFloatingActionButton(onClick = { form = true }, icon = { Icon(Icons.Outlined.Add, null) },
                text = { Text(stringResource(R.string.absences_new)) }, modifier = Modifier.align(Alignment.BottomEnd).padding(16.dp))
        }
    }
}

@OptIn(ExperimentalMaterial3Api::class)
@Composable
private fun AbsenceForm(data: JSONObject, onDismiss: () -> Unit, onDone: () -> Unit) {
    val types = data.getJSONArray("types").objects()
    var type by remember { mutableStateOf(types.firstOrNull { it.optBoolean("counts_vacation") } ?: types.firstOrNull()) }
    var typeOpen by remember { mutableStateOf(false) }
    var start by remember { mutableStateOf<LocalDate?>(null) }
    var end by remember { mutableStateOf<LocalDate?>(null) }
    var picker by remember { mutableStateOf(false) }
    var halfDay by remember { mutableStateOf(false) }
    var note by remember { mutableStateOf("") }
    var busy by remember { mutableStateOf(false) }
    var error by remember { mutableStateOf<String?>(null) }
    val scope = rememberCoroutineScope()
    val offline = stringResource(R.string.error_offline)
    val sensitive = type?.optBoolean("sensitive") == true

    AlertDialog(
        onDismissRequest = onDismiss,
        title = { Text(stringResource(R.string.absences_new)) },
        text = {
            Column(verticalArrangement = Arrangement.spacedBy(12.dp)) {
                ExposedDropdownMenuBox(expanded = typeOpen, onExpandedChange = { typeOpen = it }) {
                    OutlinedTextField(value = type?.optString("name").orEmpty(), onValueChange = {}, readOnly = true,
                        label = { Text(stringResource(R.string.absences_type)) },
                        trailingIcon = { ExposedDropdownMenuDefaults.TrailingIcon(typeOpen) },
                        modifier = Modifier.menuAnchor(MenuAnchorType.PrimaryNotEditable).fillMaxWidth())
                    ExposedDropdownMenu(expanded = typeOpen, onDismissRequest = { typeOpen = false }) {
                        types.forEach { t -> DropdownMenuItem(text = { Text(t.getString("name")) }, onClick = { type = t; typeOpen = false }) }
                    }
                }
                OutlinedButton(onClick = { picker = true }, modifier = Modifier.fillMaxWidth()) {
                    Text(if (start == null) stringResource(R.string.absences_pick_dates)
                    else Format.period(start.toString(), (end ?: start).toString()))
                }
                if (start != null && (end == null || end == start)) {
                    Row(verticalAlignment = Alignment.CenterVertically) {
                        Text(stringResource(R.string.absences_half_day), modifier = Modifier.weight(1f))
                        Switch(checked = halfDay, onCheckedChange = { halfDay = it })
                    }
                }
                if (sensitive) {
                    Text(stringResource(R.string.absences_sensitive_hint), style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
                } else {
                    OutlinedTextField(note, { note = it.take(500) }, label = { Text(stringResource(R.string.absences_note)) }, modifier = Modifier.fillMaxWidth())
                }
                error?.let { Text(it, color = MaterialTheme.colorScheme.error) }
            }
        },
        confirmButton = {
            Button(enabled = !busy && type != null && start != null, onClick = {
                busy = true
                scope.launch {
                    try {
                        val s = start!!
                        val e = end ?: s
                        AppGraph.api().post("/absences", JSONObject().put("type_id", type!!.getInt("id")).put("start", s.toString()).put("end", e.toString())
                            .put("half_day", halfDay && s == e).put("note", if (sensitive) "" else note))
                        onDone()
                    } catch (e: ApiException) { error = e.message } catch (e: OfflineException) { error = offline }
                    busy = false
                }
            }) { Text(stringResource(R.string.absences_submit)) }
        },
        dismissButton = { TextButton(onClick = onDismiss) { Text(stringResource(R.string.cancel)) } },
    )

    if (picker) {
        val pickerState = rememberDateRangePickerState()
        DatePickerDialog(
            onDismissRequest = { picker = false },
            confirmButton = {
                TextButton(enabled = pickerState.selectedStartDateMillis != null, onClick = {
                    start = pickerState.selectedStartDateMillis?.toDate()
                    end = pickerState.selectedEndDateMillis?.toDate() ?: start
                    if (start != end) halfDay = false
                    picker = false
                }) { Text(stringResource(R.string.ok)) }
            },
            dismissButton = { TextButton(onClick = { picker = false }) { Text(stringResource(R.string.cancel)) } },
        ) {
            DateRangePicker(state = pickerState, modifier = Modifier.height(480.dp), title = null, showModeToggle = false)
        }
    }
}

private fun Long.toDate(): LocalDate = Instant.ofEpochMilli(this).atZone(ZoneOffset.UTC).toLocalDate()
