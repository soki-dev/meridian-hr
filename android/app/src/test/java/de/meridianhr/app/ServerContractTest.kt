package de.meridianhr.app

import de.meridianhr.app.data.ApiClient
import de.meridianhr.app.data.ClockRepository
import de.meridianhr.app.data.ClockStore
import kotlinx.coroutines.runBlocking
import org.json.JSONArray
import org.json.JSONObject
import org.junit.Assert.assertEquals
import org.junit.Assert.assertTrue
import org.junit.Assume.assumeTrue
import org.junit.Test
import java.time.Instant

/**
 * App-Logik gegen einen echten Meridian-Server mit Demo-Daten (wird sonst übersprungen):
 *   MERIDIAN_E2E_SERVER=http://127.0.0.1:8110 ./gradlew testDebugUnitTest --tests '*ServerContractTest*'
 */
class ServerContractTest {
    private val server = System.getenv("MERIDIAN_E2E_SERVER").orEmpty()

    private class MemoryStore : ClockStore {
        override var clockCache: JSONObject? = null
        override var offlineQueue: JSONArray = JSONArray()
        override var lastPlace: String = "office"
    }

    @Test fun clockAndOfflineQueueAgainstRealServer() = runBlocking {
        assumeTrue(server.isNotEmpty())
        val info = ApiClient(server, { null }).get("/info")
        assertEquals(1, info.getInt("api"))
        val login = ApiClient(server, { null }).post("/auth/login",
            JSONObject().put("email", "gf@demo.test").put("password", "meridian-demo").put("device", "JVM-Test"))
        val token = login.getString("token")
        assertEquals("management", login.getJSONObject("user").getString("role"))

        val store = MemoryStore()
        var online = true
        var now = Instant.now().minusSeconds(3600)
        val repo = ClockRepository(store, { ApiClient(if (online) server else "http://127.0.0.1:1", { token }) }, { now })
        if (repo.refresh().getString("status") != "out") repo.act("out")

        // Offline vor einer Stunde eingestempelt (mit Sekundenbruchteilen wie Instant.toString())
        online = false
        now = Instant.now().minusSeconds(3600).plusMillis(123)
        assertTrue(repo.act("in", "client").queued)
        now = Instant.now().minusSeconds(600)
        assertTrue(repo.act("out").queued)
        online = true
        val sync = repo.sync()
        assertEquals(listOf<String>(), sync.rejected)
        assertEquals(2, sync.sent)
        val state = repo.refresh()
        assertEquals("out", state.getString("status"))
        assertTrue("Arbeitszeit heute verbucht", state.getInt("today_minutes") >= 49)

        // Jetzt online ein- und ausstempeln
        now = Instant.now()
        assertEquals("in", repo.act("in", "office").state.getString("status"))
        assertEquals("out", repo.act("out").state.getString("status"))
        ApiClient(server, { token }).post("/auth/logout")
        Unit
    }
}
