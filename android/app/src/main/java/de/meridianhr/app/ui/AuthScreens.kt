package de.meridianhr.app.ui

import android.os.Build
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.imePadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.safeDrawingPadding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.widthIn
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.KeyboardActions
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.outlined.Public
import androidx.compose.material3.Button
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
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
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.text.input.ImeAction
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.input.PasswordVisualTransformation
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.dp
import de.meridianhr.app.BuildConfig
import de.meridianhr.app.R
import de.meridianhr.app.data.ApiClient
import de.meridianhr.app.data.AppGraph
import kotlinx.coroutines.launch
import org.json.JSONObject

@Composable
private fun AuthFrame(content: @Composable () -> Unit) {
    Box(
        Modifier.fillMaxSize().background(MaterialTheme.colorScheme.background).safeDrawingPadding().imePadding()
            .verticalScroll(rememberScrollState()),
        contentAlignment = Alignment.TopCenter,
    ) {
        Column(
            Modifier.widthIn(max = 440.dp).fillMaxWidth().padding(24.dp),
            verticalArrangement = Arrangement.spacedBy(16.dp),
            horizontalAlignment = Alignment.CenterHorizontally,
        ) {
            Box(Modifier.padding(top = 32.dp).size(72.dp).background(Brand.Blue, RoundedCornerShape(20.dp)), contentAlignment = Alignment.Center) {
                Icon(Icons.Outlined.Public, null, tint = Color.White, modifier = Modifier.size(44.dp))
            }
            Text("Meridian HR", style = MaterialTheme.typography.headlineMedium)
            content()
        }
    }
}

/** Erster Start: Adresse des eigenen Meridian-Servers eingeben. */
@Composable
fun SetupScreen() {
    val session = LocalSession.current
    val scope = rememberCoroutineScope()
    var url by rememberSaveable { mutableStateOf("") }
    var busy by remember { mutableStateOf(false) }
    var error by remember { mutableStateOf<String?>(null) }
    val invalid = stringResource(R.string.setup_invalid)
    val genericOffline = stringResource(R.string.error_offline)

    fun check() {
        val norm = ApiClient.normalizeUrl(url) ?: run { error = invalid; return }
        busy = true
        error = null
        scope.launch {
            try {
                val info = ApiClient(norm, { null }).get("/info")
                if (info.optInt("api") < 1) error("not meridian")
                session.serverChosen(norm, info.optString("company"), info.optJSONObject("push"))
            } catch (e: de.meridianhr.app.data.OfflineException) {
                error = genericOffline
            } catch (e: Exception) {
                error = e.message?.takeIf { e is de.meridianhr.app.data.ApiException } ?: invalid
            }
            busy = false
        }
    }

    AuthFrame {
        Text(stringResource(R.string.setup_intro), textAlign = TextAlign.Center, color = MaterialTheme.colorScheme.onSurfaceVariant)
        OutlinedTextField(
            value = url, onValueChange = { url = it; error = null },
            label = { Text(stringResource(R.string.setup_url)) },
            placeholder = { Text("hr.deine-firma.de") },
            singleLine = true, isError = error != null,
            supportingText = { Text(error ?: stringResource(R.string.setup_url_hint)) },
            keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Uri, imeAction = ImeAction.Go),
            keyboardActions = KeyboardActions(onGo = { check() }),
            modifier = Modifier.fillMaxWidth(),
        )
        Button(onClick = ::check, enabled = !busy && url.isNotBlank(), modifier = Modifier.fillMaxWidth()) {
            if (busy) CircularProgressIndicator(Modifier.size(20.dp), strokeWidth = 2.dp) else Text(stringResource(R.string.setup_connect))
        }
    }
}

/** Anmeldung mit E-Mail und Passwort, danach ggf. Code aus der Authenticator-App. */
@Composable
fun LoginScreen(onSignedIn: () -> Unit) {
    val session = LocalSession.current
    val prefs = AppGraph.prefs
    val scope = rememberCoroutineScope()
    var email by rememberSaveable { mutableStateOf("") }
    var password by rememberSaveable { mutableStateOf("") }
    var challenge by rememberSaveable { mutableStateOf<String?>(null) }
    var code by rememberSaveable { mutableStateOf("") }
    var busy by remember { mutableStateOf(false) }
    var error by remember { mutableStateOf(session.notice) }
    val offline = stringResource(R.string.error_offline)
    val device = remember { listOfNotNull(Build.MANUFACTURER.replaceFirstChar { it.uppercase() }, Build.MODEL).distinct().joinToString(" ") }

    fun done(res: JSONObject) {
        session.loggedIn(res.getString("token"), res.getJSONObject("user"))
        onSignedIn()
    }

    fun submit() {
        busy = true
        error = null
        scope.launch {
            try {
                val api = AppGraph.api()
                val c = challenge
                if (c == null) {
                    val res = api.post("/auth/login", JSONObject().put("email", email.trim()).put("password", password)
                        .put("device", device).put("app_version", BuildConfig.VERSION_NAME))
                    if (res.optBoolean("two_factor")) challenge = res.getString("challenge") else done(res)
                } else {
                    done(api.post("/auth/2fa", JSONObject().put("challenge", c).put("code", code.trim()).put("app_version", BuildConfig.VERSION_NAME)))
                }
            } catch (e: de.meridianhr.app.data.OfflineException) {
                error = offline
            } catch (e: de.meridianhr.app.data.ApiException) {
                error = e.message
                if (e.code == "challenge_expired") { challenge = null; code = "" }
            }
            busy = false
        }
    }

    AuthFrame {
        Text(prefs.companyName?.takeIf { it.isNotEmpty() } ?: prefs.serverUrl.orEmpty(), color = MaterialTheme.colorScheme.onSurfaceVariant)
        if (challenge == null) {
            OutlinedTextField(email, { email = it }, label = { Text(stringResource(R.string.login_email)) }, singleLine = true,
                keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Email, imeAction = ImeAction.Next), modifier = Modifier.fillMaxWidth())
            OutlinedTextField(password, { password = it }, label = { Text(stringResource(R.string.login_password)) }, singleLine = true,
                visualTransformation = PasswordVisualTransformation(),
                keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Password, imeAction = ImeAction.Go),
                keyboardActions = KeyboardActions(onGo = { if (email.isNotBlank() && password.isNotEmpty()) submit() }), modifier = Modifier.fillMaxWidth())
        } else {
            Text(stringResource(R.string.login_2fa_hint), textAlign = TextAlign.Center)
            OutlinedTextField(code, { code = it.take(20) }, label = { Text(stringResource(R.string.login_2fa_code)) }, singleLine = true,
                keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.NumberPassword, imeAction = ImeAction.Go),
                keyboardActions = KeyboardActions(onGo = { submit() }), modifier = Modifier.fillMaxWidth())
        }
        error?.let { Text(it, color = MaterialTheme.colorScheme.error, textAlign = TextAlign.Center) }
        Button(onClick = ::submit, enabled = !busy && (if (challenge == null) email.isNotBlank() && password.isNotEmpty() else code.length >= 6),
            modifier = Modifier.fillMaxWidth()) {
            if (busy) CircularProgressIndicator(Modifier.size(20.dp), strokeWidth = 2.dp) else Text(stringResource(R.string.login_submit))
        }
        if (challenge != null) TextButton(onClick = { challenge = null; code = "" }) { Text(stringResource(R.string.back)) }
        else TextButton(onClick = { session.resetServer() }) { Text(stringResource(R.string.login_other_server)) }
        Text(stringResource(R.string.login_forgot_hint), style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant, textAlign = TextAlign.Center)
    }
}
