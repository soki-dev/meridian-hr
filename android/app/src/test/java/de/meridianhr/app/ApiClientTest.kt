package de.meridianhr.app

import de.meridianhr.app.data.ApiClient
import de.meridianhr.app.data.ApiException
import de.meridianhr.app.data.OfflineException
import kotlinx.coroutines.test.runTest
import okhttp3.mockwebserver.MockResponse
import okhttp3.mockwebserver.MockWebServer
import org.json.JSONObject
import org.junit.After
import org.junit.Assert.assertEquals
import org.junit.Assert.assertNull
import org.junit.Assert.assertTrue
import org.junit.Assert.fail
import org.junit.Before
import org.junit.Test

class ApiClientTest {
    private lateinit var server: MockWebServer

    @Before fun setUp() { server = MockWebServer().apply { start() } }
    @After fun tearDown() { server.shutdown() }

    @Test fun normalizesServerAddresses() {
        assertEquals("https://hr.firma.de", ApiClient.normalizeUrl("hr.firma.de"))
        assertEquals("https://costotoon.com/hr", ApiClient.normalizeUrl(" https://costotoon.com/hr/login "))
        assertEquals("https://firma.de/hr", ApiClient.normalizeUrl("firma.de/hr/install.php"))
        assertEquals("https://firma.de", ApiClient.normalizeUrl("http://firma.de/"))   // kein Klartext im Internet
        assertEquals("http://10.0.2.2:8000", ApiClient.normalizeUrl("http://10.0.2.2:8000")) // Emulator
        assertNull(ApiClient.normalizeUrl(""))
        assertNull(ApiClient.normalizeUrl("kein server"))
        assertNull(ApiClient.normalizeUrl("intranet"))
    }

    @Test fun sendsTokenInBothHeadersAndParsesJson() = runTest {
        server.enqueue(MockResponse().setBody("""{"name":"Toni"}"""))
        val api = ApiClient(server.url("/hr").toString(), { "abc123" })
        val res = api.post("/clock", JSONObject().put("action", "in"))
        assertEquals("Toni", res.getString("name"))
        val req = server.takeRequest()
        assertEquals("/hr/api/v1/clock", req.path)
        assertEquals("Bearer abc123", req.getHeader("Authorization"))
        assertEquals("abc123", req.getHeader("X-Meridian-Token"))
        assertTrue(req.body.readUtf8().contains("\"action\":\"in\""))
    }

    @Test fun mapsServerErrors() = runTest {
        server.enqueue(MockResponse().setResponseCode(422).setBody("""{"error":"absence.overlap","message":"Überschneidung"}"""))
        server.enqueue(MockResponse().setResponseCode(503).setBody("<html>Wartung</html>"))
        server.enqueue(MockResponse().setResponseCode(200).setBody("<html>Strato</html>"))
        val api = ApiClient(server.url("/").toString(), { null })
        try { api.get("/absences"); fail() } catch (e: ApiException) {
            assertEquals(422, e.status); assertEquals("absence.overlap", e.code); assertEquals("Überschneidung", e.message)
        }
        try { api.get("/info"); fail() } catch (e: ApiException) { assertEquals("maintenance", e.code) }
        try { api.get("/info"); fail() } catch (e: ApiException) { assertEquals("not_meridian", e.code) }
    }

    @Test fun unreachableServerIsOffline() = runTest {
        val url = server.url("/").toString()
        server.shutdown()
        try { ApiClient(url, { null }).get("/info"); fail() } catch (e: OfflineException) { /* erwartet */ }
    }
}
