package id.senlert.app.ui

import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.ui.res.painterResource
import id.senlert.app.R
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.unit.dp
import id.senlert.app.data.ApiClient
import id.senlert.app.data.ApiException
import id.senlert.app.data.Notifikasi
import kotlinx.coroutines.delay
import kotlinx.coroutines.launch

/** Daftar notifikasi (padanan `Mobile-Notifikasi`). Dimuat ulang tiap 60 detik. */
@Composable
fun LayarNotifikasi(api: ApiClient, onBerubah: (Int) -> Unit) {
    val scope = rememberCoroutineScope()
    var daftar by remember { mutableStateOf<List<Notifikasi>>(emptyList()) }
    var pesan by remember { mutableStateOf<String?>(null) }
    var muatUlang by remember { mutableIntStateOf(0) }

    LaunchedEffect(muatUlang) {
        while (true) {
            try {
                daftar = api.notifikasi()
                onBerubah(daftar.count { !it.dibaca })
                pesan = null
            } catch (e: ApiException) {
                pesan = e.message
            } catch (e: Exception) {
                pesan = "Notifikasi belum dapat dimuat."
            }
            delay(60_000)
        }
    }

    val hariIni = daftar.filter { hariIniWib(it.waktu) }
    val kemarin = daftar.filter { kemarinWib(it.waktu) }
    val sebelumnya = daftar.filterNot { hariIniWib(it.waktu) || kemarinWib(it.waktu) }

    Column(modifier = Modifier.fillMaxSize().background(Surface)) {
        HeaderGradien {
            Row(verticalAlignment = Alignment.CenterVertically) {
                Judul("Notifikasi", ukuran = 20, warna = Color.White, modifier = Modifier.weight(1f))
                Box(
                    modifier = Modifier.heightIn(min = 44.dp).clickable { muatUlang++ },
                    contentAlignment = Alignment.Center,
                ) {
                    Lencana("Muat ulang", Color.White.copy(alpha = 0.14f), Color.White)
                }
            }
            Spacer(Modifier.height(4.dp))
            Isi("${daftar.count { !it.dibaca }} belum dibaca", ukuran = 13, warna = Color.White.copy(alpha = 0.75f))
        }
        Column(modifier = Modifier.weight(1f).padding(16.dp), verticalArrangement = Arrangement.spacedBy(10.dp)) {
            pesan?.let { Isi(it, ukuran = 13, warna = Red600, tebal = true) }
            if (daftar.isEmpty() && pesan == null) Isi("Belum ada notifikasi.", ukuran = 14, warna = Ink400)
            LazyColumn(verticalArrangement = Arrangement.spacedBy(10.dp)) {
                if (hariIni.isNotEmpty()) {
                    item { Isi("Hari ini", ukuran = 12, warna = Ink600, tebal = true) }
                    items(hariIni) { n -> BarisNotifikasi(n) { scope.launch { tandai(api, n, { muatUlang++ }, { pesan = it }) } } }
                }
                if (kemarin.isNotEmpty()) {
                    item { Isi("Kemarin", ukuran = 12, warna = Ink600, tebal = true) }
                    items(kemarin) { n -> BarisNotifikasi(n) { scope.launch { tandai(api, n, { muatUlang++ }, { pesan = it }) } } }
                }
                if (sebelumnya.isNotEmpty()) {
                    item { Isi("Sebelumnya", ukuran = 12, warna = Ink600, tebal = true) }
                    items(sebelumnya) { n -> BarisNotifikasi(n) { scope.launch { tandai(api, n, { muatUlang++ }, { pesan = it }) } } }
                }
            }
        }
    }
}

private suspend fun tandai(api: ApiClient, n: Notifikasi, berhasil: () -> Unit, gagal: (String) -> Unit) {
    if (n.dibaca) return
    try {
        api.tandaiBaca(n.id)
        berhasil()
    } catch (e: Exception) {
        gagal("Tidak dapat menandai notifikasi.")
    }
}

/** Kartu notifikasi: ikon berwarna sesuai jenis, judul, isi, waktu, dan titik untuk yang belum dibaca. */
@Composable
private fun BarisNotifikasi(n: Notifikasi, onKlik: () -> Unit) {
    // Ikon putih di atas latar gradasi, emas memakai ikon navy (padanan `.m-notif-item .ic`).
    val (ikon, latar, warnaIkon) = when {
        n.judul.contains("SLA", true) || n.judul.contains("batas", true) -> Triple(R.drawable.ic_clock, GradasiEmas, Navy950)
        n.judul.contains("Revisi", true) || n.judul.contains("Lonjakan", true) -> Triple(R.drawable.ic_alert, GradasiMerah, Color.White)
        n.judul.contains("ditutup", true) -> Triple(R.drawable.ic_check_shield, GradasiHijau, Color.White)
        n.judul.contains("Apresiasi", true) -> Triple(R.drawable.ic_star, GradasiEmas, Navy950)
        n.judul.contains("Respon", true) || n.judul.contains("Tiket", true) -> Triple(R.drawable.ic_ticket, GradasiBiru, Color.White)
        else -> Triple(R.drawable.ic_bell, GradasiNavy, Color.White)
    }
    Kartu(modifier = Modifier.clickable(onClick = onKlik)) {
        Row(verticalAlignment = Alignment.Top) {
            Box(
                modifier = Modifier.size(34.dp).clip(RoundedCornerShape(10.dp)).background(latar),
                contentAlignment = Alignment.Center,
            ) { Ikon(ikon, warnaIkon, 16.dp) }
            Spacer(Modifier.width(12.dp))
            Column(modifier = Modifier.weight(1f)) {
                Isi(n.judul, ukuran = 14, warna = if (n.dibaca) Ink600 else Navy900, tebal = true)
                Spacer(Modifier.height(2.dp))
                Isi(n.pesan, ukuran = 13, warna = Ink700)
                Spacer(Modifier.height(4.dp))
                Isi(waktuSingkat(n.waktu), ukuran = 11, warna = Ink400)
            }
            if (!n.dibaca) {
                Box(Modifier.padding(top = 6.dp).size(8.dp).clip(CircleShape).background(Blue600))
            }
        }
    }
}
