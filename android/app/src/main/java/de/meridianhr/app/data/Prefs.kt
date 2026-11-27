package de.meridianhr.app.data

import android.content.Context
import android.content.SharedPreferences
import android.security.keystore.KeyGenParameterSpec
import android.security.keystore.KeyProperties
import android.util.Base64
import org.json.JSONArray
import org.json.JSONObject
import java.security.KeyStore
import javax.crypto.Cipher
import javax.crypto.KeyGenerator
import javax.crypto.SecretKey
import javax.crypto.spec.GCMParameterSpec

/** Was die Stempeluhr speichert – als Schnittstelle, damit sie ohne Android testbar ist. */
interface ClockStore {
    var clockCache: JSONObject?
    var offlineQueue: JSONArray
    var lastPlace: String
}

/**
 * Lokale Einstellungen. Das Anmelde-Token wird mit einem Schlüssel aus dem Android-Keystore
 * verschlüsselt (verlässt das Gerät nie, auch nicht in Backups).
 */
class Prefs(context: Context) : ClockStore {
    private val sp: SharedPreferences = context.applicationContext.getSharedPreferences("meridian", Context.MODE_PRIVATE)

    var serverUrl: String?
        get() = sp.getString("server", null)
        set(v) = sp.edit().putString("server", v).apply()

    var companyName: String?
        get() = sp.getString("company", null)
        set(v) = sp.edit().putString("company", v).apply()

    var token: String?
        get() = sp.getString("token", null)?.let { tokenCipher.decrypt(it) }
        set(v) = sp.edit().putString("token", v?.let { tokenCipher.encrypt(it) }).apply()

    /** Öffentliche Firebase-Konfiguration des Servers (oder null = kein Push). */
    var pushConfig: JSONObject?
        get() = sp.getString("push", null)?.let { runCatching { JSONObject(it) }.getOrNull() }
        set(v) = sp.edit().putString("push", v?.toString()).apply()

    var pushTokenSent: String?
        get() = sp.getString("push_sent", null)
        set(v) = sp.edit().putString("push_sent", v).apply()

    var lastNotificationId: Int
        get() = sp.getInt("last_notification", 0)
        set(v) = sp.edit().putInt("last_notification", v).apply()

    override var lastPlace: String
        get() = sp.getString("last_place", "office") ?: "office"
        set(v) = sp.edit().putString("last_place", v).apply()

    /** Letzter bekannter Stempelstatus (für Widget und Offline-Anzeige). */
    override var clockCache: JSONObject?
        get() = sp.getString("clock", null)?.let { runCatching { JSONObject(it) }.getOrNull() }
        set(v) = sp.edit().putString("clock", v?.toString()).apply()

    /** Warteschlange offline erfasster Stempelungen (JSON-Array). */
    override var offlineQueue: JSONArray
        get() = sp.getString("queue", null)?.let { runCatching { JSONArray(it) }.getOrNull() } ?: JSONArray()
        set(v) = sp.edit().putString("queue", v.toString()).apply()

    val signedIn: Boolean get() = serverUrl != null && token != null

    fun signOut() {
        sp.edit().remove("token").remove("clock").remove("queue").remove("push_sent").remove("last_notification").apply()
    }
}

/** Verschlüsselung des Tokens; Tests ohne Android-Keystore setzen eine eigene ein. */
interface TokenCipher {
    fun encrypt(plain: String): String
    fun decrypt(stored: String): String?
}

@Volatile
var tokenCipher: TokenCipher = KeystoreCipher

private object KeystoreCipher : TokenCipher {
    private const val ALIAS = "meridian-token"

    private fun key(): SecretKey {
        val ks = KeyStore.getInstance("AndroidKeyStore").apply { load(null) }
        (ks.getKey(ALIAS, null) as? SecretKey)?.let { return it }
        val gen = KeyGenerator.getInstance(KeyProperties.KEY_ALGORITHM_AES, "AndroidKeyStore")
        gen.init(
            KeyGenParameterSpec.Builder(ALIAS, KeyProperties.PURPOSE_ENCRYPT or KeyProperties.PURPOSE_DECRYPT)
                .setBlockModes(KeyProperties.BLOCK_MODE_GCM)
                .setEncryptionPaddings(KeyProperties.ENCRYPTION_PADDING_NONE)
                .build()
        )
        return gen.generateKey()
    }

    override fun encrypt(plain: String): String {
        val c = Cipher.getInstance("AES/GCM/NoPadding")
        c.init(Cipher.ENCRYPT_MODE, key())
        val out = c.iv + c.doFinal(plain.toByteArray())
        return Base64.encodeToString(out, Base64.NO_WRAP)
    }

    override fun decrypt(stored: String): String? = runCatching {
        val raw = Base64.decode(stored, Base64.NO_WRAP)
        val c = Cipher.getInstance("AES/GCM/NoPadding")
        c.init(Cipher.DECRYPT_MODE, key(), GCMParameterSpec(128, raw, 0, 12))
        String(c.doFinal(raw, 12, raw.size - 12))
    }.getOrNull()
}
