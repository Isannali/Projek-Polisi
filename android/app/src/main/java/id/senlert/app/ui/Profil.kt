package id.senlert.app.ui

import androidx.compose.foundation.background
import androidx.compose.foundation.layout.statusBarsPadding
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.ui.draw.clip
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.viewinterop.AndroidView
import androidx.core.content.ContextCompat
import androidx.core.graphics.drawable.DrawableCompat
import id.senlert.app.R
import id.senlert.app.data.PetaSatuan
import org.osmdroid.config.Configuration
import org.osmdroid.tileprovider.tilesource.TileSourceFactory
import org.osmdroid.util.BoundingBox
import org.osmdroid.util.GeoPoint
import org.osmdroid.views.MapView
import org.osmdroid.views.overlay.Marker
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.statusBarsPadding
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.toArgb
import androidx.compose.ui.unit.dp
import id.senlert.app.data.Akun
import id.senlert.app.data.ApiClient
import id.senlert.app.data.labelPeran
import kotlinx.coroutines.launch
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.border
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items

/** Profil dan akun (padanan `Mobile-Profil`). */
@Composable
fun LayarProfil(api: ApiClient, akun: Akun, keluar: () -> Unit, bukaRiwayat: (() -> Unit)? = null) {
    val scope = rememberCoroutineScope()
    var gantiSandi by remember { mutableStateOf(false) }

    if (gantiSandi) {
        LayarGantiSandi(api, selesai = { gantiSandi = false }, bisaBatal = true, batal = { gantiSandi = false })
        return
    }

    Column(modifier = Modifier.fillMaxSize().background(Surface)) {
        // Kepala profil berpusat (padanan `.m-profile-head`).
        HeaderGradien {
            Column(modifier = Modifier.fillMaxWidth(), horizontalAlignment = Alignment.CenterHorizontally) {
                Box(
                    modifier = Modifier.size(66.dp).clip(CircleShape).background(GradasiEmas),
                    contentAlignment = Alignment.Center,
                ) { Judul(akun.nama.take(2).uppercase(), ukuran = 20, warna = Navy900) }
                Spacer(Modifier.height(10.dp))
                Judul(akun.nama, ukuran = 18, warna = Color.White)
                Spacer(Modifier.height(2.dp))
                Isi(akun.peran.joinToString(" · ") { labelPeran(it.kode) }, ukuran = 12, warna = Color.White.copy(alpha = 0.72f))
            }
        }
        Column(modifier = Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(12.dp)) {
            // Kartu poin dengan garis emas di atas dan angka besar Sora (padanan `.m-points`).
            Column(
                modifier = Modifier
                    .fillMaxWidth()
                    .clip(RoundedCornerShape(14.dp))
                    .background(Color.White)
                    .border(1.dp, Line100, RoundedCornerShape(14.dp)),
            ) {
                Box(Modifier.fillMaxWidth().height(3.dp).background(Gold500))
                Column(modifier = Modifier.padding(14.dp)) {
                    Isi("POIN BULAN INI", ukuran = 11, warna = Ink600, tebal = true)
                    Judul(akun.poinBulanIni.toString(), ukuran = 32, warna = Navy900)
                }
            }
            Kartu {
                Isi("Satuan", ukuran = 12, warna = Ink600, tebal = true)
                // Nama satuan dari server; bila field belum ada, tampilkan ID satuan agar tidak kosong.
                Isi(akun.satuanNama ?: "ID ${akun.satuanId}", ukuran = 14, warna = Ink900, tebal = true)
            }
            if (bukaRiwayat != null) {
                BarisAksi("Riwayat tiket", R.drawable.ic_doc, Blue600, Ink900, chevron = true, onKlik = bukaRiwayat)
            }
            TombolGaris("Ganti kata sandi") { gantiSandi = true }
            // Keluar memakai teks merah tanpa latar gelap (padanan `.m-profile-row` merah pada artboard).
            BarisAksi("Keluar", R.drawable.ic_logout, Red600, Red600) { scope.launch { api.keluar(); keluar() } }
        }
    }
}

/** Baris aksi putih dengan garis tipis dan tinggi minimal 44 dp (padanan `.m-profile-row`). */
@Composable
private fun BarisAksi(
    teks: String,
    ikon: Int,
    warnaIkon: Color,
    warnaTeks: Color,
    chevron: Boolean = false,
    onKlik: () -> Unit,
) {
    Row(
        modifier = Modifier
            .fillMaxWidth()
            .heightIn(min = 44.dp)
            .clip(RoundedCornerShape(12.dp))
            .background(Color.White)
            .border(1.dp, Line200, RoundedCornerShape(12.dp))
            .clickable(onClick = onKlik)
            .padding(horizontal = 14.dp, vertical = 12.dp),
        verticalAlignment = Alignment.CenterVertically,
    ) {
        Ikon(ikon, warnaIkon, 17.dp)
        Spacer(Modifier.width(12.dp))
        Isi(teks, ukuran = 14, warna = warnaTeks, tebal = true, modifier = Modifier.weight(1f))
        if (chevron) Ikon(R.drawable.ic_arrow_right, Ink400, 14.dp)
    }
}

/** Peta tugas: peta OpenStreetMap dengan penanda satuan, di atas daftar tugas aktif per satuan (padanan `Mobile-Peta`). */
@Composable
fun LayarPeta(api: ApiClient, buka: (Long) -> Unit) {
    // Null selagi memuat. Setiap status aktif diminta ke server dengan ?status=<status>.
    var keadaan by remember { mutableStateOf<Map<String, KeadaanStatus>?>(null) }
    var memuatLagi by remember { mutableStateOf(false) }
    var satuan by remember { mutableStateOf<List<PetaSatuan>>(emptyList()) }
    var galat by remember { mutableStateOf<String?>(null) }
    val scope = rememberCoroutineScope()

    LaunchedEffect(Unit) {
        try {
            satuan = api.peta()
            keadaan = muatHalamanPertama(api, STATUS_AKTIF)
        } catch (e: Exception) {
            galat = e.message ?: "Gagal memuat tugas."
        }
    }

    fun muatHalamanBerikutPeta() {
        val sekarang = keadaan ?: return
        scope.launch {
            memuatLagi = true
            try {
                keadaan = muatHalamanBerikut(api, STATUS_AKTIF, sekarang)
                galat = null
            } catch (e: Exception) {
                galat = e.message ?: "Tugas berikutnya belum dapat dimuat."
            } finally {
                memuatLagi = false
            }
        }
    }

    // Jumlah tugas aktif per satuan dari /api/peta (dihitung server atas seluruh tiket, bukan halaman yang dimuat).
    val aktifPerSatuan = satuan.associate { it.nama to it.tiketBuka }
    val muatan = keadaan
    val daftar = muatan?.let { gabungTiket(it, STATUS_AKTIF) }
    val totalAktif = muatan?.let { totalStatus(it, STATUS_AKTIF) }

    Column(modifier = Modifier.fillMaxSize().background(Surface)) {
        HeaderGradien {
            Judul("Lokasi isu terdekat", ukuran = 22, warna = Color.White)
            Spacer(Modifier.height(4.dp))
            Isi(totalAktif?.let { "$it tugas aktif" } ?: "Memuat tugas...", ukuran = 12, warna = Color.White.copy(alpha = 0.75f))
        }
        Column(modifier = Modifier.weight(1f).padding(16.dp), verticalArrangement = Arrangement.spacedBy(12.dp)) {
            PetaOsm(satuan, modifier = Modifier.fillMaxWidth().height(232.dp).clip(RoundedCornerShape(16.dp)))
            galat?.let { Isi(it, ukuran = 13, warna = Red600, tebal = true) }
            when {
                daftar == null && galat == null -> Isi("Memuat tugas...", ukuran = 13, warna = Ink600)
                daftar == null -> Unit
                else -> LazyColumn(modifier = Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(12.dp)) {
                    if (totalAktif == 0) {
                        item {
                            Kartu {
                                Isi("Tidak ada tugas aktif.", ukuran = 14, warna = Ink900, tebal = true)
                            }
                        }
                    } else if (daftar.isEmpty()) {
                        item {
                            Kartu {
                                Isi("Belum ada tugas aktif di halaman yang dimuat.", ukuran = 14, warna = Ink900, tebal = true)
                            }
                        }
                    }
                    daftar.groupBy { it.satuan }.forEach { (nama, isi) ->
                        item { Isi("$nama · ${aktifPerSatuan[nama] ?: isi.size} tugas", ukuran = 14, warna = Navy900, tebal = true) }
                        items(isi) { t -> KartuTiket(t) { buka(t.id) } }
                    }
                    if (adaHalamanBerikut(muatan.orEmpty(), STATUS_AKTIF)) {
                        item {
                            TombolMuatLagi(aktif = !memuatLagi) { muatHalamanBerikutPeta() }
                        }
                    }
                }
            }
        }
    }
}

/** Peta OpenStreetMap dengan penanda satuan. Atribusi OSM wajib tampil di bawah peta. */
@Composable
fun PetaOsm(satuan: List<PetaSatuan>, modifier: Modifier = Modifier) {
    val konteks = LocalContext.current
    AndroidView(
        modifier = modifier,
        factory = { ctx ->
            Configuration.getInstance().userAgentValue = ctx.packageName
            MapView(ctx).apply {
                setTileSource(TileSourceFactory.MAPNIK)
                setMultiTouchControls(true)
                controller.setZoom(5.0)
                controller.setCenter(GeoPoint(-2.5, 118.0))
                onResume()
            }
        },
        update = { peta ->
            peta.overlays.clear()
            satuan.forEach { s ->
                val warna = when {
                    s.tiketLewat > 0 -> Red600
                    s.isu > 0 -> Gold500
                    else -> Blue500
                }
                val ikon = ContextCompat.getDrawable(konteks, R.drawable.ic_map_pin)?.mutate()?.also {
                    DrawableCompat.setTint(it, warna.toArgb())
                }
                peta.overlays.add(Marker(peta).apply {
                    position = GeoPoint(s.lintang, s.bujur)
                    title = s.nama
                    snippet = "Isu ${s.isu} · Tiket ${s.tiketBuka} · Lewat SLA ${s.tiketLewat}"
                    setAnchor(Marker.ANCHOR_CENTER, Marker.ANCHOR_BOTTOM)
                    icon = ikon
                })
            }
            val bingkai = satuan.firstNotNullOfOrNull { it.bingkai }
            if (bingkai != null) {
                // Akun satu Polda: peta dibuka di wilayah Poldanya. post: bingkai dihitung dari ukuran peta, jadi tunggu tata letak.
                peta.post { peta.zoomToBoundingBox(BoundingBox(bingkai[2], bingkai[3], bingkai[0], bingkai[1]), false) }
            } else {
                satuan.firstOrNull()?.let {
                    peta.controller.setCenter(GeoPoint(it.lintang, it.bujur))
                    peta.controller.setZoom(12.0)
                }
            }
            peta.invalidate()
        },
    )
}
