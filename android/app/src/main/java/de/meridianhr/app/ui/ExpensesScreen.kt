package de.meridianhr.app.ui

import android.graphics.BitmapFactory
import android.net.Uri
import android.util.Base64
import androidx.activity.compose.BackHandler
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.PickVisualMediaRequest
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.foundation.Image
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.outlined.ArrowBack
import androidx.compose.material.icons.outlined.Add
import androidx.compose.material.icons.outlined.AttachFile
import androidx.compose.material.icons.outlined.DeleteOutline
import androidx.compose.material.icons.outlined.PhotoCamera
import androidx.compose.material.icons.outlined.PhotoLibrary
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.Button
import androidx.compose.material3.DropdownMenuItem
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.ExposedDropdownMenuBox
import androidx.compose.material3.ExposedDropdownMenuDefaults
import androidx.compose.material3.ExtendedFloatingActionButton
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.MenuAnchorType
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.asImageBitmap
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.unit.dp
import de.meridianhr.app.R
import de.meridianhr.app.data.ApiException
import de.meridianhr.app.data.AppGraph
import de.meridianhr.app.data.OfflineException
import de.meridianhr.app.data.Receipts
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.launch
import kotlinx.coroutines.withContext
import org.json.JSONObject
import java.time.LocalDate

@Composable
fun ExpensesScreen(modifier: Modifier, initialOpen: Int? = null) {
    var open by rememberSaveable { mutableStateOf(initialOpen) }
    val id = open
    if (id != null) {
        BackHandler { open = null }
        ExpenseDetail(modifier, id, onBack = { open = null })
    } else {
        ExpenseList(modifier, onOpen = { open = it })
    }
}

@Composable
private fun ExpenseList(modifier: Modifier, onOpen: (Int) -> Unit) {
    val state = rememberLoad("/expenses") { AppGraph.api().get("/expenses") }
    var create by remember { mutableStateOf(false) }
    Box(modifier.fillMaxSize()) {
        LoadBox(state) { data ->
            val reports = data.getJSONArray("reports").objects()
            LazyColumn(contentPadding = PaddingValues(16.dp, 16.dp, 16.dp, 96.dp), verticalArrangement = Arrangement.spacedBy(12.dp)) {
                if (reports.isEmpty()) item { EmptyHint(stringResource(R.string.expenses_empty)) }
                items(reports, key = { it.getInt("id") }) { r ->
                    Panel(Modifier.clickable { onOpen(r.getInt("id")) }) {
                        Row(verticalAlignment = Alignment.CenterVertically) {
                            Text(r.getString("title"), style = MaterialTheme.typography.titleMedium, modifier = Modifier.weight(1f))
                            StatusChip(r.getString("status"), r.getString("status_label"))
                        }
                        Text(Format.money(r.optDouble("total")), color = MaterialTheme.colorScheme.onSurfaceVariant)
                    }
                }
            }
            if (create) NewReportDialog(data, onDismiss = { create = false }, onCreated = { create = false; onOpen(it) })
        }
        if (state.data != null) {
            ExtendedFloatingActionButton(onClick = { create = true }, icon = { Icon(Icons.Outlined.Add, null) },
                text = { Text(stringResource(R.string.expenses_new)) }, modifier = Modifier.align(Alignment.BottomEnd).padding(16.dp))
        }
    }
}

@Composable
private fun NewReportDialog(data: JSONObject, onDismiss: () -> Unit, onCreated: (Int) -> Unit) {
    val trips = data.getJSONArray("trips").objects()
    var title by remember { mutableStateOf("") }
    var trip by remember { mutableStateOf<JSONObject?>(null) }
    var error by remember { mutableStateOf<String?>(null) }
    val scope = rememberCoroutineScope()
    val offline = stringResource(R.string.error_offline)
    AlertDialog(
        onDismissRequest = onDismiss,
        title = { Text(stringResource(R.string.expenses_new)) },
        text = {
            Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                if (trips.isNotEmpty()) {
                    Text(stringResource(R.string.expenses_for_trip), style = MaterialTheme.typography.labelLarge)
                    trips.forEach { t ->
                        val selected = trip?.getInt("id") == t.getInt("id")
                        OutlinedButton(onClick = { trip = if (selected) null else t }, modifier = Modifier.fillMaxWidth()) {
                            Text((if (selected) "✓ " else "") + t.getString("destination") + " · " + Format.period(t.getString("start"), t.getString("end")))
                        }
                    }
                }
                if (trip == null) {
                    OutlinedTextField(title, { title = it.take(190) }, label = { Text(stringResource(R.string.expenses_title)) }, singleLine = true, modifier = Modifier.fillMaxWidth())
                }
                error?.let { Text(it, color = MaterialTheme.colorScheme.error) }
            }
        },
        confirmButton = {
            Button(enabled = trip != null || title.isNotBlank(), onClick = {
                scope.launch {
                    try {
                        val body = JSONObject().put("title", title)
                        trip?.let { body.put("trip_id", it.getInt("id")) }
                        onCreated(AppGraph.api().post("/expenses", body).getInt("id"))
                    } catch (e: ApiException) { error = e.message } catch (e: OfflineException) { error = offline }
                }
            }) { Text(stringResource(R.string.create)) }
        },
        dismissButton = { TextButton(onClick = onDismiss) { Text(stringResource(R.string.cancel)) } },
    )
}

@Composable
private fun ExpenseDetail(modifier: Modifier, id: Int, onBack: () -> Unit) {
    val state = rememberLoad("/expenses/$id", id) { AppGraph.api().get("/expenses/$id") }
    var add by remember { mutableStateOf(false) }
    var error by remember { mutableStateOf<String?>(null) }
    val scope = rememberCoroutineScope()
    val offline = stringResource(R.string.error_offline)
    Box(modifier.fillMaxSize()) {
        LoadBox(state) { r ->
            val editable = r.optBoolean("editable")
            LazyColumn(contentPadding = PaddingValues(16.dp, 8.dp, 16.dp, 96.dp), verticalArrangement = Arrangement.spacedBy(12.dp)) {
                item {
                    Row(verticalAlignment = Alignment.CenterVertically) {
                        IconButton(onClick = onBack) { Icon(Icons.AutoMirrored.Outlined.ArrowBack, stringResource(R.string.back)) }
                        Text(r.getString("title"), style = MaterialTheme.typography.titleLarge, modifier = Modifier.weight(1f))
                        StatusChip(r.getString("status"), r.getString("status_label"))
                    }
                }
                item {
                    Panel {
                        LabelValue(stringResource(R.string.expenses_per_diem), Format.money(r.optDouble("per_diem_total")))
                        LabelValue(stringResource(R.string.expenses_receipts), Format.money(r.optDouble("total") - r.optDouble("per_diem_total")))
                        LabelValue(stringResource(R.string.expenses_total), Format.money(r.optDouble("total")))
                        r.str("decision_note")?.let { Text("„$it“", style = MaterialTheme.typography.bodySmall) }
                        if (r.getJSONArray("days").length() > 0) {
                            Text(stringResource(R.string.expenses_days_hint), style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
                        }
                    }
                }
                error?.let { item { Text(it, color = MaterialTheme.colorScheme.error) } }
                val items = r.getJSONArray("items").objects()
                if (items.isEmpty()) item { EmptyHint(stringResource(R.string.expenses_no_items)) }
                items(items, key = { it.getInt("id") }) { i ->
                    Panel {
                        Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                            Column(Modifier.weight(1f)) {
                                Text(i.getString("description"), style = MaterialTheme.typography.titleMedium)
                                Text(Format.date(i.getString("date")) + " · " + i.getString("category_label") +
                                    (i.str("original_currency")?.let { c -> " · " + i.optDouble("original_amount") + " " + c } ?: ""),
                                    style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
                            }
                            if (i.optBoolean("has_receipt")) Icon(Icons.Outlined.AttachFile, stringResource(R.string.expenses_has_receipt), tint = MaterialTheme.colorScheme.onSurfaceVariant)
                            Text(Format.money(i.optDouble("amount")), style = MaterialTheme.typography.titleMedium)
                            if (editable) IconButton(onClick = {
                                scope.launch {
                                    error = try { AppGraph.api().post("/expenses/$id/items/${i.getInt("id")}/delete"); state.reload(); null }
                                    catch (e: ApiException) { e.message } catch (e: OfflineException) { offline }
                                }
                            }) { Icon(Icons.Outlined.DeleteOutline, stringResource(R.string.delete)) }
                        }
                    }
                }
                if (editable) item {
                    Button(onClick = {
                        scope.launch {
                            error = try { AppGraph.api().post("/expenses/$id/submit"); state.reload(); null }
                            catch (e: ApiException) { e.message } catch (e: OfflineException) { offline }
                        }
                    }, enabled = r.optDouble("total") > 0, modifier = Modifier.fillMaxWidth()) { Text(stringResource(R.string.expenses_submit)) }
                }
            }
            if (add) AddItemDialog(id, onDismiss = { add = false }, onDone = { add = false; state.reload() })
            if (editable) {
                ExtendedFloatingActionButton(onClick = { add = true }, icon = { Icon(Icons.Outlined.PhotoCamera, null) },
                    text = { Text(stringResource(R.string.expenses_add_item)) }, modifier = Modifier.align(Alignment.BottomEnd).padding(16.dp))
            }
        }
    }
}

@OptIn(ExperimentalMaterial3Api::class)
@Composable
private fun AddItemDialog(reportId: Int, onDismiss: () -> Unit, onDone: () -> Unit) {
    val context = LocalContext.current
    val scope = rememberCoroutineScope()
    var description by remember { mutableStateOf("") }
    var amount by remember { mutableStateOf("") }
    var date by remember { mutableStateOf(LocalDate.now().toString()) }
    var category by remember { mutableStateOf("transport") }
    var catOpen by remember { mutableStateOf(false) }
    var photo by remember { mutableStateOf<String?>(null) }
    var pendingUri by remember { mutableStateOf<Uri?>(null) }
    var busy by remember { mutableStateOf(false) }
    var error by remember { mutableStateOf<String?>(null) }
    val offline = stringResource(R.string.error_offline)
    val badAmount = stringResource(R.string.expenses_bad_amount)
    val categories = listOf("transport", "hotel", "meals", "other")
    val catLabels = mapOf("transport" to R.string.cat_transport, "hotel" to R.string.cat_hotel, "meals" to R.string.cat_meals, "other" to R.string.cat_other)

    fun load(uri: Uri) {
        scope.launch {
            busy = true
            photo = runCatching { withContext(Dispatchers.Default) { Receipts.encode(context, uri) } }.getOrNull()
            busy = false
        }
    }
    val camera = rememberLauncherForActivityResult(ActivityResultContracts.TakePicture()) { ok -> if (ok) pendingUri?.let(::load) }
    val gallery = rememberLauncherForActivityResult(ActivityResultContracts.PickVisualMedia()) { uri -> uri?.let(::load) }

    AlertDialog(
        onDismissRequest = onDismiss,
        title = { Text(stringResource(R.string.expenses_add_item)) },
        text = {
            Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
                Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                    OutlinedButton(onClick = { Receipts.newPhotoUri(context).also { pendingUri = it; camera.launch(it) } }, modifier = Modifier.weight(1f)) {
                        Icon(Icons.Outlined.PhotoCamera, null); Text(" " + stringResource(R.string.expenses_photo))
                    }
                    OutlinedButton(onClick = { gallery.launch(PickVisualMediaRequest(ActivityResultContracts.PickVisualMedia.ImageOnly)) }, modifier = Modifier.weight(1f)) {
                        Icon(Icons.Outlined.PhotoLibrary, null); Text(" " + stringResource(R.string.expenses_gallery))
                    }
                }
                photo?.let { b64 ->
                    val bmp = remember(b64) { Base64.decode(b64, Base64.NO_WRAP).let { BitmapFactory.decodeByteArray(it, 0, it.size) } }
                    if (bmp != null) Image(bmp.asImageBitmap(), stringResource(R.string.expenses_has_receipt), contentScale = ContentScale.Crop,
                        modifier = Modifier.fillMaxWidth().height(120.dp))
                }
                OutlinedTextField(description, { description = it.take(255) }, label = { Text(stringResource(R.string.expenses_description)) }, singleLine = true, modifier = Modifier.fillMaxWidth())
                Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                    OutlinedTextField(amount, { amount = it.take(12) }, label = { Text(stringResource(R.string.expenses_amount)) }, singleLine = true,
                        keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Decimal), modifier = Modifier.weight(1f))
                    OutlinedTextField(date, { date = it.take(10) }, label = { Text(stringResource(R.string.expenses_date)) }, singleLine = true, modifier = Modifier.weight(1f))
                }
                ExposedDropdownMenuBox(expanded = catOpen, onExpandedChange = { catOpen = it }) {
                    OutlinedTextField(stringResource(catLabels.getValue(category)), {}, readOnly = true, label = { Text(stringResource(R.string.expenses_category)) },
                        trailingIcon = { ExposedDropdownMenuDefaults.TrailingIcon(catOpen) },
                        modifier = Modifier.menuAnchor(MenuAnchorType.PrimaryNotEditable).fillMaxWidth())
                    ExposedDropdownMenu(expanded = catOpen, onDismissRequest = { catOpen = false }) {
                        categories.forEach { c -> DropdownMenuItem(text = { Text(stringResource(catLabels.getValue(c))) }, onClick = { category = c; catOpen = false }) }
                    }
                }
                error?.let { Text(it, color = MaterialTheme.colorScheme.error) }
            }
        },
        confirmButton = {
            Button(enabled = !busy && description.isNotBlank() && amount.isNotBlank(), onClick = {
                val value = Format.parseAmount(amount) ?: run { error = badAmount; return@Button }
                busy = true
                scope.launch {
                    try {
                        val body = JSONObject().put("description", description.trim()).put("amount", value).put("date", date).put("category", category)
                        photo?.let { body.put("receipt", JSONObject().put("name", "beleg.jpg").put("data", it)) }
                        AppGraph.api().post("/expenses/$reportId/items", body)
                        onDone()
                    } catch (e: ApiException) { error = e.message } catch (e: OfflineException) { error = offline }
                    busy = false
                }
            }) { Text(stringResource(R.string.save)) }
        },
        dismissButton = { TextButton(onClick = onDismiss) { Text(stringResource(R.string.cancel)) } },
    )
}
