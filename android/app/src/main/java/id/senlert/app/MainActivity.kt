package id.senlert.app

import android.os.Bundle
import androidx.activity.ComponentActivity
import androidx.activity.compose.setContent
import id.senlert.app.data.ApiClient
import id.senlert.app.data.SimpanSesi
import id.senlert.app.ui.SenlertApp
import id.senlert.app.ui.SenlertTema

class MainActivity : ComponentActivity() {
    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        val sesi = SimpanSesi(applicationContext)
        val api = ApiClient(sesi)

        setContent {
            SenlertTema {
                SenlertApp(sesi = sesi, api = api)
            }
        }
    }
}
