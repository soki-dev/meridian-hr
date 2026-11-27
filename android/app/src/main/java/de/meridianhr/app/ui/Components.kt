package de.meridianhr.app.ui

import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.ColumnScope
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.outlined.CloudOff
import androidx.compose.material.icons.outlined.ErrorOutline
import androidx.compose.material3.Card
import androidx.compose.material3.CardDefaults
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.runtime.staticCompositionLocalOf
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.dp
import de.meridianhr.app.R
import de.meridianhr.app.data.ApiException
import de.meridianhr.app.data.OfflineException
import org.json.JSONArray
import org.json.JSONObject

/** Zustand eines Ladevorgangs mit Neu-Laden. */
class Loadable<T>(val data: T?, val error: Throwable?, val loading: Boolean, val reload: () -> Unit)

/** Beispieldaten je API-Pfad für Vorschauen und Screenshot-Tests (statt Server). */
val LocalPreviewData = staticCompositionLocalOf<Map<String, Any>?> { null }

/**
 * Lädt Daten beim ersten Anzeigen und bei reload(). 401 führt zur Abmeldung (Token abgelaufen/entzogen).
 * [path] benennt die Daten (z. B. „/home“) – in Vorschauen kommen sie aus [LocalPreviewData].
 */
@Suppress("UNCHECKED_CAST")
@Composable
fun <T> rememberLoad(path: String, key: Any? = Unit, block: suspend () -> T): Loadable<T> {
    LocalPreviewData.current?.let { preview -> return Loadable(preview[path] as T?, null, false) {} }
    val session = LocalSession.current
    var data by remember(key) { mutableStateOf<T?>(null) }
    var error by remember(key) { mutableStateOf<Throwable?>(null) }
    var loading by remember(key) { mutableStateOf(true) }
    var tick by remember(key) { mutableIntStateOf(0) }
    LaunchedEffect(key, tick) {
        loading = true
        try {
            data = block()
            error = null
        } catch (e: ApiException) {
            if (e.status == 401) session.unauthorized() else error = e
        } catch (e: Exception) {
            error = e
        }
        loading = false
    }
    return Loadable(data, error, loading) { tick++ }
}

@Composable
fun <T> LoadBox(state: Loadable<T>, content: @Composable (T) -> Unit) {
    val d = state.data
    when {
        d != null -> content(d)
        state.error != null -> ErrorBox(state.error, state.reload)
        else -> Box(Modifier.fillMaxSize(), contentAlignment = Alignment.Center) { CircularProgressIndicator() }
    }
}

@Composable
fun errorText(e: Throwable): String = when (e) {
    is OfflineException -> stringResource(R.string.error_offline)
    is ApiException -> e.message ?: stringResource(R.string.error_generic)
    else -> stringResource(R.string.error_generic)
}

@Composable
fun ErrorBox(e: Throwable, retry: (() -> Unit)?) {
    Column(Modifier.fillMaxWidth().padding(32.dp), horizontalAlignment = Alignment.CenterHorizontally, verticalArrangement = Arrangement.spacedBy(12.dp)) {
        Icon(if (e is OfflineException) Icons.Outlined.CloudOff else Icons.Outlined.ErrorOutline, null,
            tint = MaterialTheme.colorScheme.onSurfaceVariant, modifier = Modifier.size(40.dp))
        Text(errorText(e), textAlign = TextAlign.Center, color = MaterialTheme.colorScheme.onSurfaceVariant)
        if (retry != null) TextButton(onClick = retry) { Text(stringResource(R.string.retry)) }
    }
}

@Composable
fun Panel(modifier: Modifier = Modifier, content: @Composable ColumnScope.() -> Unit) {
    Card(
        modifier = modifier.fillMaxWidth(),
        shape = RoundedCornerShape(16.dp),
        colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.surface),
        elevation = CardDefaults.cardElevation(defaultElevation = 1.dp),
    ) {
        Column(Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(8.dp), content = content)
    }
}

@Composable
fun EmptyHint(text: String) {
    Text(text, color = MaterialTheme.colorScheme.onSurfaceVariant, modifier = Modifier.fillMaxWidth().padding(24.dp), textAlign = TextAlign.Center)
}

/** Farbiger Status (genehmigt, offen, abgelehnt …). */
@Composable
fun StatusChip(status: String, label: String) {
    val color = when (status) {
        "approved", "paid", "reported" -> Brand.Green
        "rejected", "cancelled" -> Brand.Red
        "draft" -> MaterialTheme.colorScheme.onSurfaceVariant
        else -> Brand.Amber
    }
    Text(label, color = color, style = MaterialTheme.typography.labelMedium,
        modifier = Modifier.background(color.copy(alpha = 0.12f), RoundedCornerShape(8.dp)).padding(horizontal = 8.dp, vertical = 3.dp))
}

@Composable
fun Dot(color: Color) {
    Box(Modifier.size(10.dp).background(color, CircleShape))
}

@Composable
fun LabelValue(label: String, value: String) {
    Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween) {
        Text(label, color = MaterialTheme.colorScheme.onSurfaceVariant)
        Text(value, style = MaterialTheme.typography.titleMedium)
    }
}

fun parseColor(hex: String?, fallback: Color): Color =
    runCatching { Color(android.graphics.Color.parseColor(hex)) }.getOrDefault(fallback)

fun JSONArray.objects(): List<JSONObject> = (0 until length()).map { getJSONObject(it) }

fun JSONObject.str(key: String): String? = if (isNull(key)) null else optString(key).takeIf { it.isNotEmpty() }
