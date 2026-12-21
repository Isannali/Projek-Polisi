package id.senlert.app.ui

import androidx.compose.foundation.BorderStroke
import androidx.compose.foundation.Image
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.statusBarsPadding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material3.ButtonDefaults
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.Text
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
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.semantics.contentDescription
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import id.senlert.app.R
import id.senlert.app.data.Akun
import id.senlert.app.data.ApiClient
import id.senlert.app.data.ApiException
import id.senlert.app.data.TiketRingkas
import id.senlert.app.data.labelStatus
import kotlinx.coroutines.async
import kotlinx.coroutines.awaitAll
import kotlinx.coroutines.coroutineScope
import kotlinx.coroutines.launch
import androidx.compose.foundation.background

/** Status yang masuk tab "Perlu aksi". */
internal val STATUS_PERLU_AKSI = listOf("baru", "terkirim", "dalam_penanganan", "konfirmasi_lapangan", "dikembalikan")

/** Status untuk tab "Divalidasi". */
internal val STATUS_DIVALIDASI = listOf("menunggu_validasi")

/** Status untuk tab "Selesai". */
internal val STATUS_SELESAI = listOf("tertangani")

/** Tugas aktif (peta): semua status kecuali tertangani. */
internal val STATUS_AKTIF = STATUS_PERLU_AKSI + STATUS_DIVALIDASI

/** Keadaan satu status dari server: tiket yang sudah dimuat, total paginator, dan nomor halaman berikut. */
internal data class KeadaanStatus(val tiket: List<TiketRingkas>, val total: Int, val halamanSelanjutnya: Int?)

/** Muat halaman pertama setiap status secara paralel. Tiap permintaan memakai ?status=<status> ke server. */
internal suspend fun muatHalamanPertama(api: ApiClient, statuses: List<String>): Map<String, KeadaanStatus> = coroutineScope {
    statuses.map { s ->
        async {
            val halaman = api.daftarTiket(status = s, halaman = 1)
            s to KeadaanStatus(halaman.data, halaman.total, halaman.halamanSelanjutnya)
        }
    }.awaitAll().toMap()
}

/** Muat halaman berikut untuk setiap status dalam [statuses] yang masih punya halaman, lalu gabungkan ke [keadaan]. */
internal suspend fun muatHalamanBerikut(
    api: ApiClient,
    statuses: List<String>,
    keadaan: Map<String, KeadaanStatus>,
): Map<String, KeadaanStatus> = coroutineScope {
    val hasil = statuses.mapNotNull { s ->
        val lama = keadaan[s] ?: return@mapNotNull null
        val berikut = lama.halamanSelanjutnya ?: return@mapNotNull null
        async {
            val halaman = api.daftarTiket(status = s, halaman = berikut)
            s to KeadaanStatus((lama.tiket + halaman.data).distinctBy { it.id }, halaman.total, halaman.halamanSelanjutnya)
        }
    }.awaitAll()
    keadaan + hasil
}

/** Tiket dari beberapa status, terbaru (id terbesar) di atas. */
internal fun gabungTiket(keadaan: Map<String, KeadaanStatus>, statuses: List<String>): List<TiketRingkas> =
    statuses.flatMap { keadaan[it]?.tiket.orEmpty() }.distinctBy { it.id }.sortedByDescending { it.id }

/** Total menurut server untuk gabungan status. Null bila belum ada status yang termuat. */
internal fun totalStatus(keadaan: Map<String, KeadaanStatus>, statuses: List<String>): Int? =
    if (statuses.none { it in keadaan }) null else statuses.sumOf { keadaan[it]?.total ?: 0 }

/** True bila masih ada halaman berikut untuk salah satu status. */
internal fun adaHalamanBerikut(keadaan: Map<String, KeadaanStatus>, statuses: List<String>): Boolean =
    statuses.any { keadaan[it]?.halamanSelanjutnya != null }

/** Angka untuk KPI dan tab; "–" selagi jumlah dari server belum diterima. */
internal fun Int?.tampil(): String = this?.toString() ?: "–"

fun warnaUrgensi(urgensi: String): Color = when (urgensi) {
    "kritis" -> Red600
    "tinggi" -> Amber500
    "sedang" -> Gold500
    else -> Green500
}

@Composable
private fun HeaderTugas(belumDibaca: Int, baru: String, ditangani: String, direview: String, onLonceng: () -> Unit) {
    Box(Modifier.fillMaxWidth().background(Navy900)) {
        Image(
            painterResource(R.drawable.command_center), contentDescription = null,
            modifier = Modifier.matchParentSize(), contentScale = ContentScale.Crop,
        )
        Box(Modifier.matchParentSize().background(Brush.horizontalGradient(
            listOf(Color(0xF211255D), Color(0xD91A3479)),
        )))
        Column(Modifier.fillMaxWidth().statusBarsPadding().padding(horizontal = 20.dp, vertical = 12.dp)) {
            Row(verticalAlignment = Alignment.CenterVertically) {
                Image(painterResource(R.drawable.logo_polri), "Lambang Polri", Modifier.size(30.dp))
                Spacer(Modifier.width(10.dp))
                Image(painterResource(R.drawable.logo_senlert), null, Modifier.size(32.dp))
                Spacer(Modifier.width(6.dp))
                Judul("SENLERT", ukuran = 18, warna = Color.White, modifier = Modifier.weight(1f))
                TombolLonceng(belumDibaca, onLonceng)
            }
            Judul("Tugas saya", ukuran = 24, warna = Color.White)
            Spacer(Modifier.height(12.dp))
            Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                listOf("Baru" to baru, "Ditangani" to ditangani, "Direview" to direview).forEach { (label, jumlah) ->
                    Column(
                        Modifier.weight(1f).clip(RoundedCornerShape(8.dp))
                            .background(Color.White.copy(alpha = .08f)).padding(vertical = 8.dp),
                        horizontalAlignment = Alignment.CenterHorizontally,
                    ) {
                        Judul(jumlah, ukuran = 17, warna = Color.White)
                        Isi(label, ukuran = 12, warna = Color.White)
                    }
                }
            }
        }
    }
}

/** Tombol lonceng 44 dp dengan titik merah bila ada notifikasi belum dibaca. */
@Composable
private fun TombolLonceng(belumDibaca: Int, onKlik: () -> Unit) {
    Box(
        modifier = Modifier
            .size(44.dp)
            .clip(CircleShape)
            .background(Color.White.copy(alpha = 0.14f))
            .border(1.dp, Color.White.copy(alpha = 0.28f), CircleShape)
            .clickable(onClick = onKlik)
            .semantics { contentDescription = if (belumDibaca > 0) "Notifikasi, $belumDibaca belum dibaca" else "Notifikasi" },
        contentAlignment = Alignment.Center,
    ) {
        Ikon(R.drawable.ic_bell, Color.White, 18.dp)
        if (belumDibaca > 0) {
            Box(
                modifier = Modifier
                    .align(Alignment.TopEnd)
                    .padding(top = 8.dp, end = 9.dp)
                    .size(9.dp)
                    .clip(CircleShape)
                    .background(Red500)
                    .border(2.dp, Navy800, CircleShape),
            )
        }
    }
}

@Composable
fun LayarTugas(api: ApiClient, akun: Akun, buka: (Long) -> Unit, belumDibaca: Int, lonceng: () -> Unit) {
    var keadaan by remember { mutableStateOf<Map<String, KeadaanStatus>>(emptyMap()) }
    var memuatLagi by remember { mutableStateOf(false) }
    var pesan by remember { mutableStateOf<String?>(null) }
    var memuat by remember { mutableStateOf(true) }
    var muatUlang by remember { mutableIntStateOf(0) }
    var tab by remember { mutableIntStateOf(0) }
    val scope = rememberCoroutineScope()

    // Satu permintaan ?status=<status> per status, dimuat sekali saat layar dibuka. Jumlah tiap tab adalah total server.
    LaunchedEffect(akun.id, muatUlang) {
        memuat = true
        try {
            keadaan = muatHalamanPertama(api, STATUS_PERLU_AKSI + STATUS_DIVALIDASI + STATUS_SELESAI)
            pesan = null
        } catch (e: ApiException) {
            pesan = e.message
        } catch (e: Exception) {
            pesan = "Daftar tiket belum dapat dimuat."
        } finally {
            memuat = false
        }
    }

    val statusTab = if (tab == 0) STATUS_AKTIF else STATUS_SELESAI
    val statusBaru = listOf("baru", "terkirim")
    val jumlahBaru = totalStatus(keadaan, statusBaru)
    val jumlahDitangani = totalStatus(keadaan, STATUS_PERLU_AKSI - statusBaru.toSet())
    val jumlahDireview = totalStatus(keadaan, STATUS_DIVALIDASI)
    val totalTab = totalStatus(keadaan, statusTab)
    val tampil = gabungTiket(keadaan, statusTab)

    fun muatHalamanBerikutTab() {
        scope.launch {
            memuatLagi = true
            try {
                keadaan = muatHalamanBerikut(api, statusTab, keadaan)
                pesan = null
            } catch (e: ApiException) {
                pesan = e.message
            } catch (e: Exception) {
                pesan = "Tiket berikutnya belum dapat dimuat."
            } finally {
                memuatLagi = false
            }
        }
    }

    Column(modifier = Modifier.fillMaxSize().background(Surface)) {
        HeaderTugas(belumDibaca, jumlahBaru.tampil(), jumlahDitangani.tampil(), jumlahDireview.tampil(), lonceng)
        Column(modifier = Modifier.padding(horizontal = 16.dp).fillMaxSize(), verticalArrangement = Arrangement.spacedBy(12.dp)) {
            Spacer(Modifier.height(4.dp))
            TabSegmen(
                listOf(
                    "Aktif · ${totalStatus(keadaan, STATUS_AKTIF).tampil()}",
                    "Selesai · ${totalStatus(keadaan, STATUS_SELESAI).tampil()}",
                ),
                tab,
            ) { tab = it }

            pesan?.let { Isi(it, ukuran = 13, warna = Red600, tebal = true) }
            if (memuat && keadaan.isEmpty()) {
                Box(Modifier.fillMaxWidth().padding(24.dp), contentAlignment = Alignment.Center) {
                    CircularProgressIndicator(color = Blue600)
                }
            } else if (totalTab == 0) {
                Isi("Tidak ada tiket di daftar ini.", ukuran = 14, warna = Ink400)
            } else if (totalTab != null && tampil.isEmpty()) {
                Isi("Belum ada tiket di halaman yang dimuat. Muat lagi untuk halaman berikut.", ukuran = 14, warna = Ink400)
            }

            LazyColumn(verticalArrangement = Arrangement.spacedBy(10.dp), modifier = Modifier.weight(1f)) {
                items(tampil) { t -> KartuTiket(t) { buka(t.id) } }
                if (adaHalamanBerikut(keadaan, statusTab)) {
                    item {
                        TombolMuatLagi(aktif = !memuatLagi) { muatHalamanBerikutTab() }
                    }
                }
            }
        }
    }
}

/** Tombol "Muat lagi" untuk halaman berikut daftar tiket. Tinggi minimal 44dp sebagai area sentuh. */
@Composable
fun TombolMuatLagi(aktif: Boolean, onKlik: () -> Unit) {
    OutlinedButton(
        onClick = onKlik,
        enabled = aktif,
        modifier = Modifier.fillMaxWidth().heightIn(min = 44.dp),
        shape = RoundedCornerShape(999.dp),
        border = BorderStroke(1.dp, Line200),
        colors = ButtonDefaults.outlinedButtonColors(
            containerColor = Color.White,
            contentColor = Blue700,
            disabledContainerColor = Color.White,
            disabledContentColor = Ink400,
        ),
    ) {
        Text("Muat lagi", fontFamily = InterKeluarga, fontWeight = FontWeight.SemiBold, fontSize = 14.sp)
    }
}

@Composable
fun KartuTiket(t: TiketRingkas, onKlik: () -> Unit) {
    val sla = sisaSla(t.batas, t.dibuatPada)
    val lewat = sla?.lewat == true && t.status != "tertangani"
    val garis = when {
        lewat -> Red600
        t.status in listOf("baru", "terkirim") -> Blue500
        else -> Line200
    }
    val bentuk = RoundedCornerShape(12.dp)
    Column(
        Modifier.fillMaxWidth().clip(bentuk).background(Color.White)
            .border(1.dp, garis, bentuk).clickable(onClick = onKlik).padding(12.dp),
        verticalArrangement = Arrangement.spacedBy(4.dp),
    ) {
        Row(
            Modifier.fillMaxWidth(),
            horizontalArrangement = Arrangement.SpaceBetween,
            verticalAlignment = Alignment.CenterVertically,
        ) {
            LencanaUrgensi(t.urgensi)
            Isi(t.nomor, ukuran = 11, warna = Ink600, tebal = true)
        }
        Isi(t.ringkasan, ukuran = 14, warna = Ink900, tebal = true)
        Isi("${t.satuan} · ${labelStatus(t.status)}", ukuran = 12, warna = Ink600)
        if (sla != null && t.status != "tertangani") {
            Spacer(Modifier.height(10.dp))
            Row(modifier = Modifier.fillMaxWidth()) {
                Isi("Sisa waktu SLA", ukuran = 12, warna = Ink600, modifier = Modifier.weight(1f))
                Isi(sla.teks, ukuran = 12, warna = if (sla.peringatan) Red600 else Ink900, tebal = true)
            }
            sla.progres?.let { progres ->
                Spacer(Modifier.height(6.dp))
                // Bar saja tanpa angka persen, seperti `.m-sla-mini` pada artboard.
                BarSla(progres / 100f, peringatan = sla.peringatan)
            }
        }
    }
}
