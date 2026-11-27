package de.meridianhr.app.ui

import androidx.compose.foundation.layout.padding
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.outlined.BeachAccess
import androidx.compose.material.icons.outlined.Inbox
import androidx.compose.material.icons.outlined.Menu
import androidx.compose.material.icons.outlined.ReceiptLong
import androidx.compose.material.icons.outlined.Schedule
import androidx.compose.material3.Badge
import androidx.compose.material3.BadgedBox
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.NavigationBar
import androidx.compose.material3.NavigationBarItem
import androidx.compose.material3.Scaffold
import androidx.compose.material3.Text
import androidx.compose.material3.TopAppBar
import androidx.compose.material3.TopAppBarDefaults
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.res.stringResource
import de.meridianhr.app.R

enum class Tab(val title: Int, val icon: ImageVector) {
    Home(R.string.tab_home, Icons.Outlined.Schedule),
    Absences(R.string.tab_absences, Icons.Outlined.BeachAccess),
    Expenses(R.string.tab_expenses, Icons.Outlined.ReceiptLong),
    Approvals(R.string.tab_approvals, Icons.Outlined.Inbox),
    More(R.string.tab_more, Icons.Outlined.Menu),
}

@Composable
fun App(onSignedIn: () -> Unit) {
    val session = LocalSession.current
    when {
        session.server == null -> SetupScreen()
        !session.signedIn -> LoginScreen(onSignedIn)
        else -> MainScreen()
    }
}

/** Welche Bereiche die Person sieht – wie im Browser (Module, Personalakte, Freigaberecht). */
fun visibleTabs(me: org.json.JSONObject?): List<Tab> {
    if (me == null) return listOf(Tab.Home, Tab.More)
    val modules = me.optJSONObject("modules")
    val emp = me.optBoolean("has_employee")
    return buildList {
        add(Tab.Home)
        if (emp && modules?.optBoolean("absences") == true) add(Tab.Absences)
        if (emp && modules?.optBoolean("expenses") == true) add(Tab.Expenses)
        if (me.optBoolean("approver")) add(Tab.Approvals)
        add(Tab.More)
    }
}

/** Link aus einer Benachrichtigung → passender Bereich. */
fun tabForLink(link: String?): Tab? = when {
    link == null -> null
    link.startsWith("/inbox") -> Tab.Approvals
    link.startsWith("/absences") -> Tab.Absences
    link.startsWith("/expenses") -> Tab.Expenses
    link.startsWith("/time") -> Tab.Home
    else -> Tab.More
}

@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun MainScreen(start: Tab = Tab.Home) {
    val session = LocalSession.current
    var tab by rememberSaveable { mutableStateOf(start) }
    var approvals by rememberSaveable { mutableIntStateOf(0) }
    val tabs = visibleTabs(session.me)
    LaunchedEffect(session.pendingLink, tabs) {
        tabForLink(session.pendingLink)?.takeIf { it in tabs }?.let { tab = it; session.pendingLink = null }
    }
    if (tab !in tabs) tab = Tab.Home
    Scaffold(
        topBar = {
            TopAppBar(
                title = { Text(if (tab == Tab.Home) session.me?.optString("company")?.ifEmpty { null } ?: "Meridian HR" else stringResource(tab.title)) },
                colors = TopAppBarDefaults.topAppBarColors(containerColor = MaterialTheme.colorScheme.background),
            )
        },
        bottomBar = {
            NavigationBar {
                tabs.forEach { t ->
                    NavigationBarItem(
                        selected = tab == t,
                        onClick = { tab = t },
                        icon = {
                            if (t == Tab.Approvals && approvals > 0) BadgedBox(badge = { Badge { Text(approvals.toString()) } }) { Icon(t.icon, null) }
                            else Icon(t.icon, null)
                        },
                        label = { Text(stringResource(t.title), maxLines = 1) },
                    )
                }
            }
        },
        containerColor = MaterialTheme.colorScheme.background,
    ) { pad ->
        val m = Modifier.padding(pad)
        when (tab) {
            Tab.Home -> HomeScreen(m, onApprovals = { approvals = it }, openApprovals = { tab = Tab.Approvals }, openAbsences = { tab = Tab.Absences })
            Tab.Absences -> AbsencesScreen(m)
            Tab.Expenses -> ExpensesScreen(m)
            Tab.Approvals -> ApprovalsScreen(m, onCount = { approvals = it })
            Tab.More -> MoreScreen(m)
        }
    }
}
