package de.meridianhr.app.data

import android.content.Context

/** Einfache Abhängigkeiten ohne Framework: eine Instanz je Prozess. */
object AppGraph {
    lateinit var prefs: Prefs
        private set
    lateinit var clock: ClockRepository
        private set

    fun init(context: Context) {
        if (::prefs.isInitialized) return
        prefs = Prefs(context)
        clock = ClockRepository(prefs, { api() })
    }

    fun api(base: String? = null): ApiClient =
        ApiClient(base ?: prefs.serverUrl ?: error("Kein Server eingerichtet"), { prefs.token })
}
