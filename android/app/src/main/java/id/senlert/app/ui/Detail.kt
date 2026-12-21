package id.senlert.app.ui

import android.Manifest
import android.content.pm.PackageManager
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.core.content.ContextCompat
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.selection.selectable
import androidx.compose.ui.semantics.Role
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.ColumnScope
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.shape.RoundedCornerShape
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
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.text.BasicTextField
import androidx.compose.foundation.verticalScroll
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.CircularProgressIndicator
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
import androidx.compose.ui.draw.rotate
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.res.painterResource
import androidx.compose.material3.Icon
import androidx.compose.ui.text.TextStyle
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.core.content.FileProvider
import id.senlert.app.R
import id.senlert.app.data.Akun
import id.senlert.app.data.ApiClient
import id.senlert.app.data.ApiException
import id.senlert.app.data.FungsiPolres
import id.senlert.app.data.TiketDetail
import id.senlert.app.data.labelStatus
import id.senlert.app.data.tahapProgres
import kotlinx.coroutines.launch
import java.io.File
import java.util.UUID

/** Bagian tanpa kartu: judul kapital kecil lalu isi (padanan `.m-detail-sec`). */
@Composable
private fun Bagian(judul: String, isi: @Composable ColumnScope.() -> Unit) {
    Column(modifier = Modifier.fillMaxWidth()) {
        Isi(judul.uppercase(), ukuran = 11, warna = Ink600, tebal = true)
        Spacer(Modifier.height(8.dp))
        isi()
    }
}

/** Aksi yang tampil untuk peran dan status tiket (server tetap memeriksa aturan). */
private data class Aksi(val kunci: String, val teks: String)

private fun aksiTersedia(akun: Akun, t: TiketDetail): List<Aksi> {
    val status = t.status
    val daftar = mutableListOf<Aksi>()
    if (status == "terkirim" && t.boleh("tiket.mulai")) daftar += Aksi("mulai", "Mulai penanganan")
    if (status in listOf("dalam_penanganan", "konfirmasi_lapangan") && t.boleh("tiket.hasil_cek")) {
        daftar += Aksi("hasil_benar", "Hasil cek: Benar")
        daftar += Aksi("hasil_hoax", "Hasil cek: Hoax")
    }
    if (status == "dalam_penanganan" && t.boleh("tiket.konfirmasi")) daftar += Aksi("lapangan", "Konfirmasi lapangan")
    // Tidak ada aksi ajukan manual: server memajukan tiket sendiri setelah bukti penyelesaian terkirim.
    if (status in statusKerjaPic && t.boleh("tiket.bukti")) daftar += Aksi("foto", "Ambil foto bukti")
    if (status == "menunggu_validasi" && t.boleh("tiket.validasi")) {
        daftar += Aksi("tutup", "Tutup tiket (Tertangani)")
        daftar += Aksi("kembalikan", "Kembalikan ke penanganan personil")
    }
    if (status == "tertangani" && t.boleh("tiket.buka")) daftar += Aksi("buka", "Buka kembali")
    return daftar
}

/** Status ketika PIC (R8) sedang menangani tiket dan boleh melapor hasil cek lapangan. */
private val statusKerjaPic = setOf("dalam_penanganan", "konfirmasi_lapangan", "dikembalikan")

/** Isi komentar yang dicatat server saat PIC menerima tiket (lihat TiketController::terima). */
private const val KOMENTAR_TERIMA = "Tiket diterima oleh penanganan personil."

/** Teks lama sebelum istilah diganti; komentar yang sudah tersimpan masih memakainya. */
/** Teks lama, tetap dikenali. */
private const val KOMENTAR_TERIMA_TIKET = "Tiket diterima oleh penanganan personil."

private const val KOMENTAR_TERIMA_LAMA = "Tiket diterima oleh PIC."

/** PIC yang sedang menangani tiket: tombol utama di bawah layar adalah lapor hasil (padanan `Mobile-Detail`). */
private fun laporUtama(akun: Akun, t: TiketDetail): Boolean =
    akun.punya("R8") && t.status in statusKerjaPic && t.boleh("tiket.bukti") && t.boleh("tiket.ajukan")

/** Aksi utama di bagian bawah layar bila bukan lapor hasil. */
private fun aksiUtama(akun: Akun, t: TiketDetail): Aksi? = aksiTersedia(akun, t).firstOrNull()

/** Pilihan fungsi Polres berbentuk pil selebar layar. [terpilih] disorot; keterangan fungsi terpilih ditampilkan di bawah. */
@Composable
private fun PilihFungsi(daftar: List<FungsiPolres>, terpilih: String?, aktif: Boolean, onPilih: (String) -> Unit) {
    Column(modifier = Modifier.fillMaxWidth(), verticalArrangement = Arrangement.spacedBy(8.dp)) {
        daftar.forEach { f ->
            val dipilih = f.kode == terpilih
            Box(
                modifier = Modifier
                    .fillMaxWidth()
                    .heightIn(min = 44.dp)
                    .clip(RoundedCornerShape(999.dp))
                    .background(if (dipilih) Navy900 else Color.White)
                    .border(1.dp, if (dipilih) Navy900 else Line200, RoundedCornerShape(999.dp))
                    .selectable(
                        selected = dipilih,
                        enabled = aktif,
                        role = Role.RadioButton,
                        onClick = { onPilih(f.kode) },
                    )
                    .padding(horizontal = 16.dp, vertical = 10.dp),
                contentAlignment = Alignment.CenterStart,
            ) {
                Isi(f.label, ukuran = 14, warna = if (dipilih) Color.White else Ink700, tebal = dipilih)
            }
        }
        terpilih?.let { kode ->
            daftar.firstOrNull { it.kode == kode }?.let { f ->
                Isi(f.keterangan, ukuran = 12, warna = Ink600)
            }
        }
    }
}

@Composable
fun LayarDetail(api: ApiClient, akun: Akun, id: Long, kembali: () -> Unit) {
    val scope = rememberCoroutineScope()
    val context = androidx.compose.ui.platform.LocalContext.current
    var detail by remember { mutableStateOf<TiketDetail?>(null) }
    var pesan by remember { mutableStateOf<String?>(null) }
    var sibuk by remember { mutableStateOf(false) }
    var muatUlang by remember { mutableIntStateOf(0) }
    var komentar by remember { mutableStateOf("") }
    var dialog by remember { mutableStateOf<Aksi?>(null) }
    var alasan by remember { mutableStateOf("") }
    var fotoTertunda by remember { mutableStateOf<File?>(null) }
    var laporTerbuka by remember { mutableStateOf(false) }
    var diterima by remember(id) { mutableStateOf(false) }
    var fungsiPilihan by remember(id) { mutableStateOf<String?>(null) }
    var perintahFungsi by remember(id) { mutableStateOf<String?>(null) }
    var instruksi by remember(id) { mutableStateOf("") }
    var tindakan by remember(id) { mutableStateOf<String?>(null) }
    var tautanSelesai by remember(id) { mutableStateOf("") }
    /** Isi saat kamera dibuka untuk bukti penyelesaian: jenis tindakan dan tautan publikasi. */
    var penyelesaianTertunda by remember { mutableStateOf<Pair<String, String>?>(null) }

    LaunchedEffect(id, muatUlang) {
        try {
            detail = api.detailTiket(id)
            pesan = null
        } catch (e: ApiException) {
            pesan = e.message
        } catch (e: Exception) {
            pesan = "Rincian tiket belum dapat dimuat."
        }
    }

    fun jalankan(aksi: suspend () -> Unit) {
        sibuk = true
        pesan = null
        scope.launch {
            try {
                aksi()
                muatUlang++
            } catch (e: ApiException) {
                pesan = e.message
            } catch (e: Exception) {
                pesan = "Tidak dapat terhubung ke server."
            } finally {
                sibuk = false
            }
        }
    }

    val kamera = rememberLauncherForActivityResult(ActivityResultContracts.TakePicture()) { berhasil ->
        val berkas = fotoTertunda
        fotoTertunda = null
        val selesai = penyelesaianTertunda
        penyelesaianTertunda = null
        if (berhasil && berkas != null) jalankan {
            if (selesai == null) {
                api.unggahBerkas(id, berkas, "foto")
            } else {
                api.unggahBerkas(id, berkas, "foto", "penyelesaian", selesai.first, selesai.second)
                tautanSelesai = ""
                tindakan = null
            }
        }
    }

    fun bukaKamera() {
        val folder = File(context.cacheDir, "bukti").apply { mkdirs() }
        val berkas = File(folder, "${UUID.randomUUID()}.jpg")
        fotoTertunda = berkas
        val uri = FileProvider.getUriForFile(context, "${context.packageName}.fileprovider", berkas)
        kamera.launch(uri)
    }

    val izinKamera = rememberLauncherForActivityResult(ActivityResultContracts.RequestPermission()) { diberi ->
        if (diberi) bukaKamera()
    }

    fun eksekusi(a: Aksi) {
        when (a.kunci) {
            "mulai" -> jalankan { api.ubahStatus(id, "dalam_penanganan") }
            "hasil_benar" -> jalankan { api.hasilCek(id, "benar") }
            "hasil_hoax" -> jalankan { api.hasilCek(id, "hoax") }
            "lapangan" -> jalankan { api.ubahStatus(id, "konfirmasi_lapangan") }
            "teruskan_piket" -> jalankan { api.teruskanPiket(id) }
            "tutup" -> jalankan { api.ubahStatus(id, "tertangani") }
            "kembalikan", "buka" -> dialog = a
            "foto" -> {
                penyelesaianTertunda = null
                val izin = ContextCompat.checkSelfPermission(context, Manifest.permission.CAMERA) == PackageManager.PERMISSION_GRANTED
                if (izin) bukaKamera() else izinKamera.launch(Manifest.permission.CAMERA)
            }
        }
    }

    val t = detail
    if (laporTerbuka) {
        LayarLapor(api, akun, id, batal = { laporTerbuka = false }, selesai = kembali)
        return
    }
    Column(modifier = Modifier.fillMaxSize().background(Surface)) {
        if (t == null) {
            pesan?.let { Isi(it, ukuran = 14, warna = Red600, tebal = true, modifier = Modifier.padding(16.dp)) }
            if (pesan == null) {
                Box(Modifier.fillMaxSize(), contentAlignment = Alignment.Center) {
                    CircularProgressIndicator(color = Blue600)
                }
            }
            return@Column
        }

        // Hero navy (padanan `.m-detail-hero`).
        HeaderGradien {
            Row(verticalAlignment = Alignment.CenterVertically) {
                Box(
                    modifier = Modifier.heightIn(min = 44.dp).clickable(onClick = kembali),
                    contentAlignment = Alignment.CenterStart,
                ) {
                    // Panah dari sprite ikon, diputar 180 derajat (padanan `.m-back .icon`), bukan glyph teks.
                    Row(verticalAlignment = Alignment.CenterVertically) {
                        Icon(
                            painter = painterResource(R.drawable.ic_arrow_right),
                            contentDescription = null,
                            tint = Color.White,
                            modifier = Modifier.size(16.dp).rotate(180f),
                        )
                        Spacer(Modifier.width(6.dp))
                        Isi("Tugas", ukuran = 13, warna = Color.White, tebal = true)
                    }
                }
                Spacer(Modifier.weight(1f))
                Isi(t.nomor, ukuran = 12, warna = Gold300, tebal = true)
            }
            Spacer(Modifier.height(10.dp))
            Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                LencanaUrgensi(t.urgensi)
                Lencana(labelStatus(t.status), GoldLatar, GoldTeks)
            }
            Spacer(Modifier.height(12.dp))
            Judul(t.ringkasan, ukuran = 18, warna = Color.White)
        }

        Column(
            modifier = Modifier
                .weight(1f)
                .verticalScroll(rememberScrollState())
                .padding(16.dp),
            verticalArrangement = Arrangement.spacedBy(16.dp),
        ) {
            // Blok SLA navy dengan garis emas di atas (padanan `.m-sla`).
            Column(modifier = Modifier.fillMaxWidth().clip(RoundedCornerShape(14.dp)).background(GradasiNavy)) {
                Box(Modifier.fillMaxWidth().height(3.dp).background(Gold500))
                Column(modifier = Modifier.padding(14.dp)) {
                    Isi("SISA WAKTU SLA", ukuran = 11, warna = Color.White.copy(alpha = 0.65f), tebal = true)
                    sisaSla(t.batas, t.dibuatPada)?.let { sla ->
                        Judul(sla.teks, ukuran = 28, warna = Color.White)
                        sla.progres?.let { progres ->
                            Spacer(Modifier.height(8.dp))
                            Box(
                                modifier = Modifier
                                    .fillMaxWidth()
                                    .height(6.dp)
                                    .clip(RoundedCornerShape(999.dp))
                                    .background(Color.White.copy(alpha = 0.18f)),
                            ) {
                                Box(
                                    modifier = Modifier
                                        .fillMaxWidth(progres.coerceIn(0, 100) / 100f)
                                        .height(6.dp)
                                        .clip(RoundedCornerShape(999.dp))
                                        .background(GradasiEmas),
                                )
                            }
                        }
                        Spacer(Modifier.height(8.dp))
                        Isi("Batas respons ${waktuSingkat(t.batas)}", ukuran = 12, warna = Color.White.copy(alpha = 0.8f))
                    }
                }
            }

            Bagian("Informasi tiket") {
                BarisKv("Wilayah", t.wilayah ?: t.satuan)
                BarisKv("Satuan", t.satuan)
                BarisKv("Penanganan personil", when (t.picId) {
                    null -> "Belum ditunjuk"
                    akun.id -> "Anda"
                    else -> "Petugas #${t.picId}"
                })
                BarisKv("Fungsi", t.fungsi?.let { kode -> t.daftarFungsi.firstOrNull { it.kode == kode }?.label ?: kode } ?: "Belum ditetapkan")
                BarisKv("Dibuat", waktuSingkat(t.dibuatPada))
                t.poin?.let { BarisKv("Poin respons", it.toString()) }
                t.poinPenyelesaian?.let { BarisKv("Poin penyelesaian", it.toString()) }
            }

            // PIC yang ditugaskan dapat menerima tiket. Tidak ditampilkan untuk tiket yang sudah tertangani.
            if (t.picId == akun.id && t.status != "tertangani") {
                val sudahDiterima = diterima || t.komentar.any { it.isi == KOMENTAR_TERIMA || it.isi == KOMENTAR_TERIMA_TIKET || it.isi == KOMENTAR_TERIMA_LAMA }
                Kartu {
                    Isi("Penugasan", ukuran = 15, warna = Navy900, tebal = true)
                    Spacer(Modifier.height(8.dp))
                    if (sudahDiterima) {
                        Isi("Tiket sudah diterima. Komentar penerimaan tercatat di riwayat.", ukuran = 13, warna = Green600, tebal = true)
                    } else {
                        TombolGelap("Terima tiket", aktif = !sibuk) {
                            jalankan {
                                api.terimaTiket(id)
                                diterima = true
                            }
                        }
                    }
                }
            }

            // Penetapan fungsi penanganan.
            if (t.boleh("tiket.fungsi") && t.status != "tertangani") {
                val terpilihFungsi = fungsiPilihan ?: t.fungsi
                Kartu {
                    Isi("Fungsi penanganan", ukuran = 15, warna = Navy900, tebal = true)
                    Spacer(Modifier.height(8.dp))
                    PilihFungsi(t.daftarFungsi, terpilihFungsi, aktif = !sibuk) { fungsiPilihan = it }
                    Spacer(Modifier.height(12.dp))
                    TombolGelap("Simpan fungsi", aktif = !sibuk && terpilihFungsi != null && terpilihFungsi != t.fungsi) {
                        val fungsi = terpilihFungsi ?: return@TombolGelap
                        jalankan { api.tetapkanFungsi(id, fungsi) }
                    }
                }
            }

            // Perintah ke fungsi, dan daftar perintah dengan tombol selesai.
            val bolehPerintah = t.boleh("tiket.perintah") && t.status != "tertangani"
            val bolehSelesai = t.boleh("tiket.bukti")
            if (bolehPerintah || t.perintah.isNotEmpty()) {
                Kartu {
                    Isi("Perintah ke Piket Fungsi", ukuran = 15, warna = Navy900, tebal = true)
                    if (bolehPerintah) {
                        Spacer(Modifier.height(8.dp))
                        PilihFungsi(t.daftarFungsi, perintahFungsi, aktif = !sibuk) { perintahFungsi = it }
                        Spacer(Modifier.height(10.dp))
                        BasicTextField(
                            value = instruksi,
                            onValueChange = { instruksi = it },
                            enabled = !sibuk,
                            minLines = 3,
                            textStyle = TextStyle(color = Ink900, fontSize = 15.sp, fontFamily = InterKeluarga),
                            decorationBox = { isian ->
                                Box {
                                    if (instruksi.isEmpty()) {
                                        Isi("Tulis instruksi untuk fungsi tujuan, misalnya lokasi, waktu, dan tindakan yang diminta.", ukuran = 14, warna = Ink400)
                                    }
                                    isian()
                                }
                            },
                            modifier = Modifier.fillMaxWidth().clip(RoundedCornerShape(10.dp)).background(Surface).padding(12.dp),
                        )
                        Spacer(Modifier.height(8.dp))
                        TombolGelap("Kirim perintah", aktif = !sibuk && perintahFungsi != null && instruksi.isNotBlank()) {
                            val fungsi = perintahFungsi ?: return@TombolGelap
                            val isi = instruksi.trim()
                            jalankan {
                                api.perintahkanFungsi(id, fungsi, isi)
                                instruksi = ""
                                perintahFungsi = null
                            }
                        }
                    }
                    if (t.perintah.isNotEmpty()) {
                        if (bolehPerintah) {
                            Spacer(Modifier.height(12.dp))
                            Box(Modifier.fillMaxWidth().height(1.dp).background(Line100))
                        }
                        t.perintah.forEach { p ->
                            Spacer(Modifier.height(10.dp))
                            Row(verticalAlignment = Alignment.CenterVertically) {
                                Isi(p.fungsiLabel, ukuran = 13, warna = Ink900, tebal = true, modifier = Modifier.weight(1f))
                                if (p.selesaiPada != null) {
                                    Lencana("Selesai", GreenLatar, Green600)
                                } else {
                                    Lencana("Menunggu", AmberLatar, Amber600)
                                }
                            }
                            Spacer(Modifier.height(4.dp))
                            Isi(p.instruksi, ukuran = 13, warna = Ink700)
                            Isi(waktuSingkat(p.dibuatPada), ukuran = 12, warna = Ink600)
                            if (p.selesaiPada == null && bolehSelesai) {
                                Spacer(Modifier.height(8.dp))
                                TombolGaris("Tandai selesai", aktif = !sibuk) {
                                    jalankan { api.tandaiPerintahSelesai(id, p.id) }
                                }
                            }
                        }
                    }
                }
            }

            // Bukti penyelesaian: setelah ada respons awal. Wajib jenis tindakan, tautan publikasi, dan foto.
            if (t.boleh("tiket.bukti") && t.status in statusKerjaPic && t.bukti.any { it.tahap == "respons" }) {
                Kartu {
                    Isi("Bukti penyelesaian", ukuran = 15, warna = Navy900, tebal = true)
                    Isi("Tiket diajukan validasi otomatis setelah bukti ini terkirim.", ukuran = 12, warna = Ink600)
                    Spacer(Modifier.height(8.dp))
                    t.jenisTindakan.forEach { (kode, nama) ->
                        if (tindakan == kode) {
                            TombolGelap(nama, aktif = !sibuk) { tindakan = kode }
                        } else {
                            TombolGaris(nama, aktif = !sibuk) { tindakan = kode }
                        }
                        Spacer(Modifier.height(6.dp))
                    }
                    BasicTextField(
                        value = tautanSelesai,
                        onValueChange = { tautanSelesai = it },
                        enabled = !sibuk,
                        singleLine = true,
                        textStyle = TextStyle(color = Ink900, fontSize = 15.sp, fontFamily = InterKeluarga),
                        decorationBox = { isian ->
                            Box {
                                if (tautanSelesai.isEmpty()) Isi("https:// tautan publikasi resmi", ukuran = 14, warna = Ink400)
                                isian()
                            }
                        },
                        modifier = Modifier.fillMaxWidth().clip(RoundedCornerShape(10.dp)).background(Surface).padding(12.dp),
                    )
                    Spacer(Modifier.height(8.dp))
                    val tautanBersih = tautanSelesai.trim()
                    TombolGelap("Ambil foto dan kirim", aktif = !sibuk && tindakan != null && tautanBersih.startsWith("http")) {
                        penyelesaianTertunda = tindakan!! to tautanBersih
                        val izin = ContextCompat.checkSelfPermission(context, Manifest.permission.CAMERA) == PackageManager.PERMISSION_GRANTED
                        if (izin) bukaKamera() else izinKamera.launch(Manifest.permission.CAMERA)
                    }
                }
            }

            Bagian("Disposisi") {
                Column(modifier = Modifier.fillMaxWidth().clip(RoundedCornerShape(12.dp)).background(Blue100).padding(12.dp)) {
                    Isi(t.rekomendasi ?: "Belum ada disposisi tertulis.", ukuran = 13, warna = Ink700)
                }
            }

            Bagian("Progres") {
                LangkahProgres(tahapProgres(t.status))
            }

            val lainnya = if (laporUtama(akun, t)) aksiTersedia(akun, t) else aksiTersedia(akun, t).drop(1)
            if (lainnya.isNotEmpty()) {
                Kartu {
                    Isi("Aksi lainnya", ukuran = 15, warna = Navy900, tebal = true)
                    Spacer(Modifier.height(8.dp))
                    lainnya.forEach { a ->
                        TombolGaris(a.teks, aktif = !sibuk) { eksekusi(a) }
                        Spacer(Modifier.height(8.dp))
                    }
                }
            }

            Kartu {
                Isi("Sumber konten (${t.sumber.size})", ukuran = 15, warna = Navy900, tebal = true)
                if (t.sumber.isEmpty()) Isi("Belum ada sumber konten untuk isu ini.", ukuran = 13, warna = Ink600)
                t.sumber.forEach { s ->
                    Spacer(Modifier.height(8.dp))
                    Isi(s.platform, ukuran = 12, warna = Ink600)
                    Isi(s.teks, ukuran = 13, warna = Ink700)
                    TautanAman(s.tautan)
                }
            }

            Kartu {
                Isi("Bukti (${t.bukti.size})", ukuran = 15, warna = Navy900, tebal = true)
                if (t.bukti.isEmpty()) Isi("Belum ada bukti.", ukuran = 13, warna = Ink600)
                t.bukti.forEach { b ->
                    Spacer(Modifier.height(8.dp))
                    val tahap = if (b.tahap == "penyelesaian") "Penyelesaian" else "Respons"
                    val jenisAksi = t.jenisTindakan.firstOrNull { it.first == b.tindakan }?.second
                    Isi("${waktuSingkat(b.waktu)} · $tahap · ${b.jenis}${jenisAksi?.let { " · $it" } ?: ""}", ukuran = 12, warna = Ink600)
                    BuktiBerkas(t.id, b, api)
                    TautanAman(b.tautan)
                }
            }

            Kartu {
                Isi("Riwayat status", ukuran = 15, warna = Navy900, tebal = true)
                t.log.forEach { baris ->
                    Isi("${waktuSingkat(baris.waktu)} · ${labelStatus(baris.ke)}${baris.catatan?.let { " — $it" } ?: ""}", ukuran = 12, warna = Ink700)
                }
            }

            Kartu {
                Isi("Komentar", ukuran = 15, warna = Navy900, tebal = true)
                t.komentar.forEach { k -> Isi("${waktuSingkat(k.waktu)}: ${k.isi}", ukuran = 13, warna = Ink700) }
                if (t.boleh("tiket.komentar")) {
                    Spacer(Modifier.height(6.dp))
                    BasicTextField(
                        value = komentar,
                        onValueChange = { komentar = it },
                        textStyle = TextStyle(color = Ink900, fontSize = 15.sp, fontFamily = InterKeluarga),
                        modifier = Modifier.fillMaxWidth().clip(androidx.compose.foundation.shape.RoundedCornerShape(10.dp)).background(Surface).padding(12.dp),
                    )
                    Spacer(Modifier.height(8.dp))
                    TombolGelap("Kirim komentar", aktif = !sibuk && komentar.isNotBlank()) {
                        val isi = komentar.trim()
                        komentar = ""
                        jalankan { api.komentar(id, isi) }
                    }
                }
            }
            pesan?.let { Isi(it, ukuran = 13, warna = Red600, tebal = true) }
            Spacer(Modifier.height(90.dp))
        }

        // Sticky: aksi utama (padanan `.m-sticky`).
        Column(modifier = Modifier.fillMaxWidth().background(Color.White).padding(16.dp)) {
            val utama = aksiUtama(akun, t)
            when {
                laporUtama(akun, t) -> TombolEmas("Lapor hasil cek lapangan", aktif = !sibuk) { laporTerbuka = true }
                utama != null -> TombolEmas(utama.teks, aktif = !sibuk) { eksekusi(utama) }
                else -> TombolGaris("Tidak ada aksi", aktif = false) {}
            }
        }
    }

    dialog?.let { a ->
        AlertDialog(
            onDismissRequest = { dialog = null },
            title = { Judul(if (a.kunci == "buka") "Alasan membuka kembali" else "Alasan pengembalian", ukuran = 16) },
            text = {
                BasicTextField(
                    value = alasan,
                    onValueChange = { alasan = it },
                    textStyle = TextStyle(color = Ink900, fontSize = 15.sp, fontFamily = InterKeluarga),
                    modifier = Modifier.fillMaxWidth().clip(androidx.compose.foundation.shape.RoundedCornerShape(10.dp)).background(Surface).padding(12.dp),
                )
            },
            confirmButton = {
                TombolGelap("Simpan", aktif = alasan.isNotBlank()) {
                    val catatan = alasan.trim()
                    val ke = if (a.kunci == "buka") "dalam_penanganan" else "dikembalikan"
                    dialog = null
                    alasan = ""
                    jalankan { api.ubahStatus(id, ke, catatan) }
                }
            },
            dismissButton = { TombolGaris("Batal") { dialog = null } },
        )
    }
}
