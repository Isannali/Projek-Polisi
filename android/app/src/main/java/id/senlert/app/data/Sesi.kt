package id.senlert.app.data

import android.content.Context
import androidx.security.crypto.EncryptedSharedPreferences
import androidx.security.crypto.MasterKey

/** Penyimpanan token API, terenkripsi di perangkat (PRD 15.4). */
class SimpanSesi(context: Context) {
    private val prefs = EncryptedSharedPreferences.create(
        context,
        "senlert_sesi",
        MasterKey.Builder(context).setKeyScheme(MasterKey.KeyScheme.AES256_GCM).build(),
        EncryptedSharedPreferences.PrefKeyEncryptionScheme.AES256_SIV,
        EncryptedSharedPreferences.PrefValueEncryptionScheme.AES256_GCM,
    )

    fun token(): String? = prefs.getString(KUNCI_TOKEN, null)

    fun simpanToken(token: String) {
        prefs.edit().putString(KUNCI_TOKEN, token).apply()
    }

    fun hapus() {
        prefs.edit().clear().apply()
    }

    private companion object {
        const val KUNCI_TOKEN = "token"
    }
}
