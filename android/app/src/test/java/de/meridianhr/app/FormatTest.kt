package de.meridianhr.app

import de.meridianhr.app.ui.Format
import de.meridianhr.app.ui.Tab
import de.meridianhr.app.ui.tabForLink
import de.meridianhr.app.ui.visibleTabs
import org.json.JSONObject
import org.junit.Assert.assertEquals
import org.junit.Assert.assertNull
import org.junit.Test
import java.time.ZoneId
import java.util.Locale

class FormatTest {
    @Test fun formats() {
        assertEquals("7:30 h", Format.minutes(450))
        assertEquals("0:05 h", Format.minutes(5))
        assertEquals("09:15", Format.time("2026-11-27T08:15:00Z", ZoneId.of("Europe/Berlin")))
        assertEquals("2,5", Format.days(2.5, Locale.GERMANY))
        assertEquals("3", Format.days(3.0, Locale.GERMANY))
        assertEquals("89,90 €", Format.money(89.9).replace(' ', ' '))
    }

    @Test fun parsesAmounts() {
        assertEquals(89.9, Format.parseAmount("89,90")!!, 0.001)
        assertEquals(1234.5, Format.parseAmount("1.234,50 €")!!, 0.001)
        assertEquals(12.0, Format.parseAmount("12")!!, 0.001)
        assertNull(Format.parseAmount("0"))
        assertNull(Format.parseAmount("abc"))
    }

    @Test fun tabsFollowModulesAndRights() {
        val me = JSONObject().put("has_employee", true).put("approver", false)
            .put("modules", JSONObject().put("absences", true).put("expenses", false))
        assertEquals(listOf(Tab.Home, Tab.Absences, Tab.More), visibleTabs(me))
        me.put("approver", true).getJSONObject("modules").put("expenses", true)
        assertEquals(listOf(Tab.Home, Tab.Absences, Tab.Expenses, Tab.Approvals, Tab.More), visibleTabs(me))
        me.put("has_employee", false)
        assertEquals(listOf(Tab.Home, Tab.Approvals, Tab.More), visibleTabs(me))
        assertEquals(Tab.Approvals, tabForLink("/inbox"))
        assertEquals(Tab.Expenses, tabForLink("/expenses/12"))
    }
}
