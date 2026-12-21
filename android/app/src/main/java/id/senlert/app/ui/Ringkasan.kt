package id.senlert.app.ui

import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.unit.dp
import id.senlert.app.R
import id.senlert.app.data.Akun
import id.senlert.app.data.ApiClient
import id.senlert.app.data.ApiException
import id.senlert.app.data.Dashboard
import id.senlert.app.data.IsuRingkas

/** Ringkasan pimpinan (padanan `Mobile-Ringkasan`). */
@Composable
fun LayarRingkasan(api: ApiClient, akun: Akun, belumDibaca: Int) {
    var data by remember { mutableStateOf<Dashboard?>(null) }
    var alarm by remember { mutableStateOf<List<IsuRingkas>>(emptyList()) }
    var pesan by remember { mutableStateOf<String?>(null) }

    LaunchedEffect(akun.id) {
        try {
            data = api.dashboard()
            alarm = api.isuKritis()
            pesan = null
        } catch (e: ApiException) {
            pesan = e.message
        } catch (e: Exception) {
            pesan = "Ringkasan belum dapat dimuat."
        }
    }

    Column(modifier = Modifier.fillMaxSize().background(Surface).verticalScroll(rememberScrollState())) {
        HeaderGradien {
            Row(verticalAlignment = Alignment.CenterVertically) {
                Ikon(R.drawable.ic_star, Gold300, 20.dp)
                Spacer(Modifier.width(8.dp))
                // Wordmark: "SEN" putih, "LERT" biru-400 (DESIGN_GUIDE 2.1).
                Judul("SEN", ukuran = 15, warna = Color.White)
                Judul("LERT", ukuran = 15, warna = Blue400)
                Spacer(Modifier.weight(1f))
                Lencana("Nasional", Color.White.copy(alpha = 0.12f), Color.White)
            }
            Spacer(Modifier.height(14.dp))
            Judul("Ringkasan", ukuran = 20, warna = Color.White)
            Spacer(Modifier.height(4.dp))
            Isi(tanggalHariIni(), ukuran = 12, warna = Color.White.copy(alpha = 0.7f))
        }

        val d = data
        Column(modifier = Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(12.dp)) {
            pesan?.let { Isi(it, ukuran = 13, warna = Red600, tebal = true) }
            if (d == null && pesan == null) {
                Box(Modifier.fillMaxWidth().padding(24.dp), contentAlignment = Alignment.Center) {
                    CircularProgressIndicator(color = Blue600)
                }
            }
            if (d != null) {
                val sentimenTotal = d.sentimen.values.sum().coerceAtLeast(1)
                val positif = (d.sentimen["positif"] ?: 0) * 100 / sentimenTotal
                Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                    Row(horizontalArrangement = Arrangement.spacedBy(8.dp), modifier = Modifier.fillMaxWidth()) {
                        KotakKpi("ALARM AKTIF", (d.kritis + d.tinggi).toString(), Modifier.weight(1f), "${d.kritis} kritis", catatanBaik = false)
                        KotakKpi("TIKET TERBUKA", (d.totalTiket - d.tertangani).toString(), Modifier.weight(1f), "${d.melewatiSla} lewat SLA", catatanBaik = false)
                    }
                    Row(horizontalArrangement = Arrangement.spacedBy(8.dp), modifier = Modifier.fillMaxWidth()) {
                        KotakKpi("POIN RATA-RATA", "%.1f".format(d.poinRataRata), Modifier.weight(1f), "dari tiket tertangani")
                        KotakKpi("SENTIMEN POSITIF", "$positif%", Modifier.weight(1f), "${d.sentimen["negatif"] ?: 0} negatif", catatanBaik = false)
                    }
                }

                Kartu {
                    Judul("Progres tiket", ukuran = 15)
                    Spacer(Modifier.height(10.dp))
                    val kelompok = listOf(
                        Triple("Terkirim", listOf("baru", "terkirim"), warnaStatus("terkirim")),
                        Triple("Penanganan", listOf("dalam_penanganan", "konfirmasi_lapangan", "dikembalikan"), warnaStatus("dalam_penanganan")),
                        Triple("Validasi", listOf("menunggu_validasi"), warnaStatus("menunggu_validasi")),
                        Triple("Tertangani", listOf("tertangani"), warnaStatus("tertangani")),
                    )
                    val jumlah = kelompok.map { (_, kode, _) -> kode.sumOf { d.perStatus[it] ?: 0 } }
                    val total = jumlah.sum().coerceAtLeast(1)
                    Row(modifier = Modifier.fillMaxWidth().height(14.dp).clip(RoundedCornerShape(999.dp)).background(SurfaceAlt)) {
                        kelompok.forEachIndexed { i, (_, _, warna) ->
                            if (jumlah[i] > 0) {
                                Box(Modifier.weight(jumlah[i].toFloat() / total).fillMaxSize().background(warna))
                            }
                        }
                    }
                    Spacer(Modifier.height(10.dp))
                    kelompok.forEachIndexed { i, (label, _, warna) ->
                        Row(modifier = Modifier.fillMaxWidth().padding(vertical = 2.dp)) {
                            Box(Modifier.size(10.dp).clip(RoundedCornerShape(3.dp)).background(warna))
                            Spacer(Modifier.width(8.dp))
                            Isi(label, ukuran = 13, warna = Ink700, modifier = Modifier.weight(1f))
                            Isi(jumlah[i].toString(), ukuran = 13, warna = Ink900, tebal = true)
                        }
                    }
                }

                Kartu {
                    Row(verticalAlignment = Alignment.CenterVertically) {
                        Judul("Alarm kritis", ukuran = 15, modifier = Modifier.weight(1f))
                        Isi("${alarm.size} isu", ukuran = 12, warna = Ink400)
                    }
                    Spacer(Modifier.height(8.dp))
                    if (alarm.isEmpty()) Isi("Tidak ada isu kritis.", ukuran = 13, warna = Ink400)
                    alarm.take(3).forEach { a ->
                        Row(modifier = Modifier.fillMaxWidth().padding(vertical = 6.dp)) {
                            Box(Modifier.width(4.dp).height(38.dp).background(Red600))
                            Spacer(Modifier.width(10.dp))
                            Column(modifier = Modifier.weight(1f)) {
                                Isi(a.ringkasan, ukuran = 14, warna = Ink900, tebal = true)
                                Isi("${a.topik ?: "umum"} · skor ${"%.0f".format(a.skor)}${if (a.lonjakan) " · lonjakan" else ""}", ukuran = 12, warna = Ink600)
                            }
                        }
                    }
                }

                Kartu {
                    Judul("Topik teramai", ukuran = 15)
                    Spacer(Modifier.height(8.dp))
                    val maks = (d.topik.values.maxOrNull() ?: 1).coerceAtLeast(1)
                    if (d.topik.isEmpty()) Isi("Belum ada konten.", ukuran = 13, warna = Ink400)
                    d.topik.entries.sortedByDescending { it.value }.take(5).forEach { (topik, jumlah) ->
                        Row(verticalAlignment = Alignment.CenterVertically, modifier = Modifier.padding(vertical = 4.dp)) {
                            Isi(topik.replace('_', ' '), ukuran = 13, warna = Ink700, modifier = Modifier.width(120.dp))
                            BarSla(jumlah.toFloat() / maks, peringatan = false)
                            Spacer(Modifier.width(8.dp))
                            Isi(jumlah.toString(), ukuran = 13, warna = Ink900, tebal = true)
                        }
                    }
                }
            }
        }
    }
}

/** Daftar alarm (isu kritis) untuk tab Alarm. */
@Composable
fun LayarAlarm(api: ApiClient, akun: Akun) {
    var daftar by remember { mutableStateOf<List<IsuRingkas>>(emptyList()) }
    var pesan by remember { mutableStateOf<String?>(null) }
    LaunchedEffect(akun.id) {
        try {
            daftar = api.isuKritis()
        } catch (e: Exception) {
            pesan = "Alarm belum dapat dimuat."
        }
    }
    Column(modifier = Modifier.fillMaxSize().background(Surface).padding(16.dp), verticalArrangement = Arrangement.spacedBy(10.dp)) {
        Judul("Alarm", ukuran = 22)
        pesan?.let { Isi(it, ukuran = 13, warna = Red600, tebal = true) }
        if (daftar.isEmpty() && pesan == null) Isi("Tidak ada alarm kritis.", ukuran = 14, warna = Ink400)
        LazyColumn(verticalArrangement = Arrangement.spacedBy(10.dp)) {
            items(daftar) { a ->
                Kartu(aksen = Red600) {
                    Isi(a.ringkasan, ukuran = 15, warna = Ink900, tebal = true)
                    Spacer(Modifier.height(4.dp))
                    Isi("${a.topik ?: "umum"} · skor ${"%.0f".format(a.skor)} · ${a.verifikasi.replace('_', ' ')}", ukuran = 12, warna = Ink600)
                }
            }
        }
    }
}
