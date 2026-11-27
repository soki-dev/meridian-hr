package de.meridianhr.app

import android.view.LayoutInflater
import android.widget.Button
import android.widget.TextView
import androidx.compose.runtime.Composable
import androidx.compose.runtime.CompositionLocalProvider
import app.cash.paparazzi.DeviceConfig
import app.cash.paparazzi.Paparazzi
import com.android.resources.NightMode
import de.meridianhr.app.data.AppGraph
import de.meridianhr.app.ui.LocalPreviewData
import de.meridianhr.app.ui.LocalSession
import de.meridianhr.app.ui.LoginScreen
import de.meridianhr.app.ui.MainScreen
import de.meridianhr.app.ui.MeridianTheme
import de.meridianhr.app.ui.Session
import de.meridianhr.app.ui.SetupScreen
import de.meridianhr.app.ui.Tab
import org.json.JSONObject
import org.junit.Rule
import org.junit.Test
import java.util.Locale

/**
 * Bildschirme mit echten Server-Antworten (Demo-Firma, src/test/resources/preview) rendern:
 *   ./gradlew recordPaparazziDebug   → app/src/test/snapshots/images/
 */
class ScreenshotTest {
    @get:Rule val paparazzi = Paparazzi(deviceConfig = DeviceConfig.PIXEL_6.copy(locale = "de"), showSystemUi = false, maxPercentDifference = 0.1)

    private fun json(name: String) = JSONObject(javaClass.getResource("/preview/$name.json")!!.readText())

    private val data: Map<String, Any> by lazy {
        val expense = json("expense")
        mapOf("/home" to json("home"), "/absences" to json("absences"), "/expenses" to json("expenses"),
            "/expenses/${expense.getInt("id")}" to expense, "/approvals" to json("approvals"), "/notifications" to json("notifications"))
    }

    private fun render(dark: Boolean = false, content: @Composable () -> Unit) {
        Locale.setDefault(Locale.GERMANY)
        AppGraph.init(paparazzi.context)
        val session = Session(paparazzi.context).apply { me = json("home").getJSONObject("me") }
        paparazzi.snapshot {
            MeridianTheme(dark = dark) {
                CompositionLocalProvider(LocalSession provides session, LocalPreviewData provides data) { content() }
            }
        }
    }

    @Test fun setup() = render { SetupScreen() }
    @Test fun login() = render { LoginScreen {} }
    @Test fun home() = render { MainScreen(Tab.Home) }
    @Test fun homeDark() = render(dark = true) { MainScreen(Tab.Home) }
    @Test fun absences() = render { MainScreen(Tab.Absences) }
    @Test fun expenses() = render { MainScreen(Tab.Expenses) }
    @Test fun approvals() = render {
        LocalSessionOverride(json("home").getJSONObject("me").put("approver", true).put("first_name", "Jonas")) { MainScreen(Tab.Approvals) }
    }
    @Test fun more() = render { MainScreen(Tab.More) }
    @Test fun expenseDetail() = render {
        androidx.compose.material3.Surface(color = androidx.compose.material3.MaterialTheme.colorScheme.background) {
            de.meridianhr.app.ui.ExpensesScreen(androidx.compose.ui.Modifier, initialOpen = json("expense").getInt("id"))
        }
    }

    @Test fun widget() {
        val v = LayoutInflater.from(paparazzi.context).inflate(R.layout.widget_clock, null)
        v.findViewById<TextView>(R.id.widget_status).text = "Eingestempelt"
        v.findViewById<TextView>(R.id.widget_since).text = "seit 08:12 Uhr"
        v.findViewById<Button>(R.id.widget_button).apply { text = "Ausstempeln"; setBackgroundResource(R.drawable.widget_button_out) }
        val frame = android.widget.FrameLayout(paparazzi.context).apply {
            setBackgroundColor(0xFF5B6780.toInt()); setPadding(24, 400, 24, 1400)
            addView(v, android.widget.FrameLayout.LayoutParams(android.widget.FrameLayout.LayoutParams.MATCH_PARENT, 220))
        }
        paparazzi.snapshot(frame)
    }

    @Composable
    private fun LocalSessionOverride(me: JSONObject, content: @Composable () -> Unit) {
        val s = LocalSession.current.apply { this.me = me }
        CompositionLocalProvider(LocalSession provides s) { content() }
    }

    @Suppress("unused") private val night = NightMode.NIGHT
}
