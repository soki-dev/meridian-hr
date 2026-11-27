package de.meridianhr.app

import de.meridianhr.app.data.ApiClient
import de.meridianhr.app.data.ApiException
import de.meridianhr.app.data.ClockRepository
import de.meridianhr.app.data.ClockStore
import kotlinx.coroutines.test.runTest
import okhttp3.mockwebserver.Dispatcher
import okhttp3.mockwebserver.MockResponse
import okhttp3.mockwebserver.MockWebServer
import okhttp3.mockwebserver.RecordedRequest
import org.json.JSONArray
import org.json.JSONObject
import org.junit.After
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertTrue
import org.junit.Assert.fail
import org.junit.Before
import org.junit.Test
import java.time.Instant

class ClockRepositoryTest {
    private class MemoryStore : ClockStore {
        override var clockCache: JSONObject? = null
        override var offlineQueue: JSONArray = JSONArray()
        override var lastPlace: String = "office"
    }

    private lateinit var server: MockWebServer
    private val store = MemoryStore()
    private var online = true
    private val received = mutableListOf<JSONObject>()
    private var clock = Instant.parse("2026-11-27T08:00:00Z")

    @Before fun setUp() {
        server = MockWebServer()
        server.dispatcher = object : Dispatcher() {
            override fun dispatch(request: RecordedRequest): MockResponse {
                val body = request.body.readUtf8().takeIf { it.isNotEmpty() }?.let { JSONObject(it) }
                if (request.method == "POST") {
                    received += body!!
                    if (body.optString("client_ref") == "too-old") {
                        return MockResponse().setResponseCode(422).setBody("""{"error":"time.offline_too_old","message":"Zu alt"}""")
                    }
                    val status = if (body.getString("action") == "in") "in" else "out"
                    return MockResponse().setBody(JSONObject().put("status", status).put("since", body.optString("at")).toString())
                }
                return MockResponse().setBody("""{"status":"out"}""")
            }
        }
        server.start()
    }

    @After fun tearDown() { server.shutdown() }

    private fun repo(): ClockRepository {
        val base = server.url("/").toString()
        // „Offline“ = Anfrage an einen Port, auf dem niemand lauscht
        return ClockRepository(store, { ApiClient(if (online) base else "http://127.0.0.1:1", { "t" }) }, { clock })
    }

    @Test fun onlinePunchIsSentDirectly() = runTest {
        val r = repo().act("in", "home")
        assertFalse(r.queued)
        assertEquals("in", store.clockCache!!.getString("status"))
        assertEquals("home", store.lastPlace)
        assertEquals("home", received.single().getString("place"))
        assertTrue(received.single().getString("client_ref").isNotEmpty())
    }

    @Test fun offlinePunchesAreQueuedAndSentInOrder() = runTest {
        online = false
        val repo = repo()
        val a = repo.act("in", "office")
        assertTrue(a.queued)
        assertEquals("in", store.clockCache!!.getString("status"))
        clock = clock.plusSeconds(8 * 3600)
        assertTrue(repo.toggle().queued)             // Ausstempeln, ebenfalls offline
        assertEquals("out", store.clockCache!!.getString("status"))
        assertEquals(2, repo.pending)
        try { repo.act("break"); fail() } catch (e: ApiException) { assertEquals("offline_break", e.code) }

        online = true
        val sync = repo.sync()
        assertEquals(2, sync.sent)
        assertEquals(0, repo.pending)
        assertEquals(listOf("in", "out"), received.map { it.getString("action") })
        assertEquals("2026-11-27T08:00:00Z", received[0].getString("at"))   // Zeitpunkt des Tippens, nicht des Sendens
        assertEquals("2026-11-27T16:00:00Z", received[1].getString("at"))
    }

    @Test fun rejectedPunchIsDroppedAndReported() = runTest {
        store.offlineQueue = JSONArray()
            .put(JSONObject().put("action", "in").put("client_ref", "too-old").put("at", "2026-11-20T08:00:00Z"))
            .put(JSONObject().put("action", "in").put("client_ref", "ok").put("at", "2026-11-27T08:00:00Z"))
        val sync = repo().sync()
        assertEquals(1, sync.sent)
        assertEquals(listOf("Zu alt"), sync.rejected)
        assertEquals(0, store.offlineQueue.length())
    }

    @Test fun newPunchWaitsBehindOlderQueuedOnes() = runTest {
        online = false
        repo().act("in", "office")
        online = true
        val r = repo().act("out")
        assertFalse(r.queued)
        assertEquals(listOf("in", "out"), received.map { it.getString("action") })
    }
}
