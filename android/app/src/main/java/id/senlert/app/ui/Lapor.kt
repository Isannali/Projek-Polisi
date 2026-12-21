package id.senlert.app.ui

import android.Manifest
import android.graphics.BitmapFactory
import android.content.pm.PackageManager
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.foundation.Image
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.IntrinsicSize
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.statusBarsPadding
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.BasicTextField
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.foundation.verticalScroll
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
import androidx.compose.ui.graphics.ImageBitmap
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.asImageBitmap
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.TextStyle
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.core.content.ContextCompat
import androidx.core.content.FileProvider
import id.senlert.app.R
import id.senlert.app.data.Akun
import id.senlert.app.data.ApiClient
import id.senlert.app.data.ApiException
import id.senlert.app.data.TiketDetail
import id.senlert.app.data.TiketRingkas
import id.senlert.app.data.labelStatus
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.async
import kotlinx.coroutines.awaitAll
import kotlinx.coroutines.coroutineScope
import kotlinx.coroutines.launch
import kotlinx.coroutines.withContext
import java.io.File
import java.util.UUID

private const val HASIL_BENAR = "benar"
private const val HASIL_HOAKS = "hoax"

/** Status tiket yang masih menerima hasil cek (sama dengan server). */
private val statusHasilCek = setOf("dalam_penanganan", "konfirmasi_lapangan")

/**
 * Lapor hasil cek (padanan `Mobile-Lapor` dan `Mobile-Lapor-Hoaks`). Dua jalur dalam satu layar:
 * Benar (tindakan dan bukti) atau Hoaks (fakta sebenarnya).
 *
 * Syarat server sebelum tiket diajukan validasi: ada bukti respons awal, lalu bukti penyelesaian berupa
 * berkas, tautan publikasi, dan jenis tindakan dalam satu unggahan. Karena itu layar ini memakai dua langkah:
 * bila respons awal belum ada, berkas pertama diunggah sebagai respons; setelah itu berkas disimpan dulu dan
 * dikirim bersama tautan dan tindakan saat Kirim.
 *
 * Urutan kirim: hasil cek (bila punya haknya), komentar, lalu bukti penyelesaian. Server sendiri memajukan
 * tiket ke Menunggu validasi begitu bukti penyelesaian masuk (dan semua penerima link selesai), jadi tidak ada
 * panggilan ubah status. Tanpa hak mencatat hasil cek (bawaan: hanya Piket Polres), temuan ditulis di komentar.
 *
 * Tiap langkah kirim dicatat sekali. Hasil cek dan komentar menambah baris yang tidak bisa diganti,
 * jadi bila langkah berikutnya gagal, coba ulang hanya melanjutkan langkah yang belum berhasil.
 */
@Composable
fun LayarLapor(api: ApiClient, akun: Akun, id: Long, batal: () -> Unit, selesai: () -> Unit) {
    val scope = rememberCoroutineScope()
    val context = LocalContext.current
    var hasil by remember { mutableStateOf(HASIL_BENAR) }
    var kodeTindakan by remember { mutableStateOf<String?>(null) }
    var detail by remember { mutableStateOf<TiketDetail?>(null) }
    var fakta by remember { mutableStateOf("") }
    var balasan by remember { mutableStateOf("") }
    var tautan by remember { mutableStateOf("") }
    var berkasPenyelesaian by remember { mutableStateOf<File?>(null) }
    var jenisBerkas by remember { mutableStateOf("foto") }
    var sibuk by remember { mutableStateOf(false) }
    var pesan by remember { mutableStateOf<String?>(null) }
    var terkirim by remember { mutableStateOf(false) }
    var hasilTerkirim by remember { mutableStateOf(false) }
    var komentarTerkirim by remember { mutableStateOf(false) }
    var penyelesaianTerkirim by remember { mutableStateOf(false) }
    var info by remember { mutableStateOf<String?>(null) }
    var berkasTertunda by remember { mutableStateOf<File?>(null) }
    var kameraVideoDiminta by remember { mutableStateOf(false) }

    LaunchedEffect(id) {
        try {
            detail = api.detailTiket(id)
        } catch (e: ApiException) {
            pesan = e.message
        } catch (e: Exception) {
            pesan = "Rincian tiket belum dapat dimuat."
        }
    }
    val responsAda = detail?.bukti?.any { it.tahap == "respons" } == true

    /** Respons awal diunggah langsung. Setelah itu berkas hanya disimpan sampai Kirim (bukti penyelesaian). */
    fun unggah(berkas: File, jenis: String) {
        if (responsAda) {
            berkasPenyelesaian = berkas
            jenisBerkas = jenis
            return
        }
        sibuk = true
        pesan = null
        scope.launch {
            try {
                api.unggahBerkas(id, berkas, jenis)
                detail = api.detailTiket(id)
            } catch (e: ApiException) {
                pesan = e.message
            } catch (e: Exception) {
                pesan = "Berkas belum terunggah."
            } finally {
                sibuk = false
            }
        }
    }

    val kameraFoto = rememberLauncherForActivityResult(ActivityResultContracts.TakePicture()) { berhasil ->
        val berkas = berkasTertunda
        berkasTertunda = null
        if (berhasil && berkas != null) unggah(berkas, "foto")
    }
    val kameraVideo = rememberLauncherForActivityResult(ActivityResultContracts.CaptureVideo()) { berhasil ->
        val berkas = berkasTertunda
        berkasTertunda = null
        if (berhasil && berkas != null) unggah(berkas, "video")
    }

    fun bukaKamera(video: Boolean) {
        val folder = File(context.cacheDir, "bukti").apply { mkdirs() }
        val berkas = File(folder, "${UUID.randomUUID()}.${if (video) "mp4" else "jpg"}")
        berkasTertunda = berkas
        val uri = FileProvider.getUriForFile(context, "${context.packageName}.fileprovider", berkas)
        if (video) kameraVideo.launch(uri) else kameraFoto.launch(uri)
    }

    val izinKamera = rememberLauncherForActivityResult(ActivityResultContracts.RequestPermission()) { diberi ->
        if (diberi) bukaKamera(kameraVideoDiminta)
    }

    fun mintaKamera(video: Boolean) {
        val izin = ContextCompat.checkSelfPermission(context, Manifest.permission.CAMERA) == PackageManager.PERMISSION_GRANTED
        if (izin) {
            bukaKamera(video)
        } else {
            kameraVideoDiminta = video
            izinKamera.launch(Manifest.permission.CAMERA)
        }
    }

    fun susunKomentar(denganTemuan: Boolean): String {
        val bagian = mutableListOf<String>()
        if (denganTemuan) bagian += "Temuan lapangan: ${if (hasil == HASIL_HOAKS) "Hoaks" else "Benar"}"
        if (hasil == HASIL_HOAKS) {
            if (fakta.isNotBlank()) bagian += "Fakta sebenarnya: ${fakta.trim()}"
        } else {
            detail?.jenisTindakan?.firstOrNull { it.first == kodeTindakan }?.let { bagian += "Tindakan: ${it.second}" }
        }
        if (balasan.isNotBlank()) bagian += "Balasan ke publik: ${balasan.trim()}"
        return bagian.joinToString("\n")
    }

    fun kirim() {
        val tautanBersih = tautan.trim()
        val tindakanKirim = if (hasil == HASIL_HOAKS) (kodeTindakan ?: "klarifikasi_resmi") else kodeTindakan
        val berkas = berkasPenyelesaian
        // Semua syarat dicek sebelum ada yang terkirim, karena hasil cek dan komentar tidak bisa ditarik.
        when {
            !responsAda -> { pesan = "Unggah bukti respons awal dulu."; return }
            tindakanKirim == null -> { pesan = "Pilih jenis tindakan."; return }
            !penyelesaianTerkirim && !(tautanBersih.startsWith("https://") || tautanBersih.startsWith("http://")) -> {
                pesan = "Link publikasi wajib diisi dan diawali https:// atau http://."
                return
            }
            !penyelesaianTerkirim && berkas == null -> { pesan = "Ambil foto bukti penyelesaian."; return }
        }
        sibuk = true
        pesan = null
        info = null
        scope.launch {
            try {
                val tiket = api.detailTiket(id)
                val catatHasil = tiket.boleh("tiket.hasil_cek") && tiket.status in statusHasilCek
                if (!hasilTerkirim) {
                    if (catatHasil) api.hasilCek(id, hasil)
                    hasilTerkirim = true
                }
                if (!komentarTerkirim) {
                    val isi = susunKomentar(denganTemuan = !catatHasil)
                    if (isi.isNotBlank() && tiket.boleh("tiket.komentar")) api.komentar(id, isi)
                    komentarTerkirim = true
                }
                if (!penyelesaianTerkirim) {
                    api.unggahBerkas(id, berkas!!, jenisBerkas, "penyelesaian", tindakanKirim, tautanBersih)
                    penyelesaianTerkirim = true
                }
                // Server memajukan tiket sendiri; bila belum (masih ada penerima link yang belum selesai), tunggu.
                if (api.detailTiket(id).status == "menunggu_validasi") {
                    terkirim = true
                } else {
                    info = "Bukti terkirim. Tiket diajukan otomatis setelah semua penerima link menyelesaikan bagiannya."
                }
            } catch (e: ApiException) {
                pesan = e.message
            } catch (e: Exception) {
                pesan = "Tidak dapat terhubung ke server. Coba kirim lagi."
            } finally {
                sibuk = false
            }
        }
    }

    if (terkirim) {
        LayarTerkirimHasil(api, akun, id, hasil, 1, selesai)
        return
    }

    val hoaks = hasil == HASIL_HOAKS
    Column(modifier = Modifier.fillMaxSize().background(Surface)) {
        HeaderGradien {
            Isi("← Detail", ukuran = 13, warna = Color.White, tebal = true, modifier = Modifier.clickable(onClick = batal))
            Spacer(Modifier.height(12.dp))
            Judul(if (hoaks) "Lapor hasil (Hoaks)" else "Lapor hasil (Benar)", ukuran = 22, warna = Color.White)
            Spacer(Modifier.height(4.dp))
            Isi("Catat hasil cek lapangan dan bukti foto.", ukuran = 13, warna = Color.White.copy(alpha = 0.75f))
        }

        Column(
            modifier = Modifier.weight(1f).verticalScroll(rememberScrollState()).padding(16.dp),
            verticalArrangement = Arrangement.spacedBy(12.dp),
        ) {
            Kartu {
                Isi("Hasil cek lapangan", ukuran = 15, warna = Navy900, tebal = true)
                Spacer(Modifier.height(8.dp))
                Row(horizontalArrangement = Arrangement.spacedBy(8.dp), modifier = Modifier.fillMaxWidth()) {
                    PilihanHasil(
                        judul = "Benar",
                        keterangan = "Ada kejadian atau keluhan",
                        terpilih = !hoaks,
                        aktif = !hasilTerkirim && !sibuk,
                        modifier = Modifier.weight(1f),
                    ) { hasil = HASIL_BENAR }
                    PilihanHasil(
                        judul = "Hoaks",
                        keterangan = "Tidak ada kejadian nyata",
                        terpilih = hoaks,
                        aktif = !hasilTerkirim && !sibuk,
                        modifier = Modifier.weight(1f),
                        merah = true,
                    ) { hasil = HASIL_HOAKS }
                }
            }

            if (hoaks) {
                Kartu {
                    Isi("Fakta sebenarnya", ukuran = 15, warna = Navy900, tebal = true)
                    Spacer(Modifier.height(6.dp))
                    KolomTeks(fakta, { fakta = it }, baris = 3, aktif = !hasilTerkirim)
                }
            } else {
                Kartu {
                    Isi("Jenis tindakan", ukuran = 15, warna = Navy900, tebal = true)
                    Spacer(Modifier.height(8.dp))
                    detail?.jenisTindakan?.forEach { (kode, nama) ->
                        val aktif = !sibuk && !penyelesaianTerkirim
                        if (kodeTindakan == kode) {
                            TombolGelap(nama, aktif = aktif) { kodeTindakan = kode }
                        } else {
                            TombolGaris(nama, aktif = aktif) { kodeTindakan = kode }
                        }
                        Spacer(Modifier.height(6.dp))
                    }
                }
            }

            Kartu {
                Isi(if (responsAda) "Bukti penyelesaian" else "Respons awal", ukuran = 15, warna = Navy900, tebal = true)
                Spacer(Modifier.height(4.dp))
                Isi(
                    when {
                        detail == null -> "Memuat rincian tiket…"
                        !responsAda -> "Unggah foto atau video respons awal dulu. Setelah itu isi bukti penyelesaian."
                        penyelesaianTerkirim -> "Bukti penyelesaian sudah terkirim."
                        berkasPenyelesaian == null -> "Ambil foto penyelesaian. Dikirim bersama tindakan dan link publikasi."
                        else -> "1 berkas siap dikirim."
                    },
                    ukuran = 13,
                    warna = Ink600,
                )
                Spacer(Modifier.height(10.dp))
                Row(horizontalArrangement = Arrangement.spacedBy(8.dp), modifier = Modifier.fillMaxWidth()) {
                    val bisaAmbil = !sibuk && !terkirim && !penyelesaianTerkirim && detail != null
                    TombolGaris(if (berkasPenyelesaian != null) "Ambil ulang foto" else "Ambil foto", modifier = Modifier.weight(1f), aktif = bisaAmbil) { mintaKamera(false) }
                }
            }

            Kartu {
                Isi("Balasan ke publik", ukuran = 15, warna = Navy900, tebal = true)
                Spacer(Modifier.height(6.dp))
                KolomTeks(balasan, { balasan = it }, baris = 3, aktif = !terkirim)
            }

            Kartu {
                Isi("Link publikasi", ukuran = 15, warna = Navy900, tebal = true)
                Spacer(Modifier.height(6.dp))
                KolomTeks(tautan, { tautan = it }, jenis = KeyboardType.Uri, aktif = !penyelesaianTerkirim)
                Spacer(Modifier.height(6.dp))
                Isi("Klarifikasi resmi, doorstop, konpres, atau balasan di akun resmi.", ukuran = 12, warna = Ink600)
            }

            pesan?.let { Isi(it, ukuran = 13, warna = Red600, tebal = true) }
            info?.let { Isi(it, ukuran = 13, warna = Ink600, tebal = true) }
            if (sibuk) CircularProgressIndicator(color = Blue600)
        }

        Column(modifier = Modifier.fillMaxWidth().background(Color.White).padding(16.dp)) {
            TombolEmas(
                "Kirim untuk validasi",
                aktif = !sibuk && !terkirim && detail != null,
            ) { kirim() }
        }
    }
}

/**
 * Satu pilihan Benar atau Hoaks (padanan `.m-choice`, tinggi minimal 72 dp). Terpilih diberi garis dan latar biru,
 * atau merah untuk Hoaks.
 */
@Composable
private fun PilihanHasil(
    judul: String,
    keterangan: String,
    terpilih: Boolean,
    aktif: Boolean,
    modifier: Modifier = Modifier,
    merah: Boolean = false,
    onPilih: () -> Unit,
) {
    val garis = if (merah) Red600 else Blue600
    val latar = if (merah) RedLatar else Blue100
    Column(
        modifier = modifier
            .heightIn(min = 72.dp)
            .clip(RoundedCornerShape(14.dp))
            .background(if (terpilih) latar else Color.White)
            .border(1.5.dp, if (terpilih) garis else Line200, RoundedCornerShape(14.dp))
            .clickable(enabled = aktif, onClick = onPilih)
            .padding(12.dp),
    ) {
        Isi(judul, ukuran = 15, warna = if (terpilih) (if (merah) Red700 else Blue700) else Navy900, tebal = true)
        Spacer(Modifier.height(2.dp))
        Isi(keterangan, ukuran = 12, warna = Ink600)
    }
}

@Composable
private fun KolomTeks(
    nilai: String,
    onUbah: (String) -> Unit,
    baris: Int = 1,
    jenis: KeyboardType = KeyboardType.Text,
    aktif: Boolean = true,
) {
    BasicTextField(
        value = nilai,
        onValueChange = onUbah,
        enabled = aktif,
        singleLine = baris <= 1,
        minLines = baris,
        keyboardOptions = KeyboardOptions(keyboardType = jenis),
        textStyle = TextStyle(color = Ink900, fontSize = 15.sp, fontFamily = InterKeluarga),
        modifier = Modifier.fillMaxWidth().clip(RoundedCornerShape(10.dp)).background(Surface).padding(12.dp),
    )
}

/** Konfirmasi setelah hasil terkirim (padanan `Mobile-Terkirim`). */
@Composable
private fun LayarTerkirimHasil(api: ApiClient, akun: Akun, id: Long, hasil: String, jumlahBerkas: Int, selesai: () -> Unit) {
    var tiket by remember { mutableStateOf<TiketDetail?>(null) }
    LaunchedEffect(id) { tiket = try { api.detailTiket(id) } catch (e: Exception) { null } }

    Column(
        modifier = Modifier.fillMaxSize().background(Surface).statusBarsPadding().verticalScroll(rememberScrollState()).padding(20.dp),
        verticalArrangement = Arrangement.spacedBy(14.dp),
        horizontalAlignment = Alignment.CenterHorizontally,
    ) {
        Box(modifier = Modifier.size(64.dp).clip(CircleShape).background(GradasiHijau), contentAlignment = Alignment.Center) {
            Ikon(R.drawable.ic_check_shield, Color.White, 36.dp)
        }
        Judul("Terkirim untuk validasi", ukuran = 22, warna = Navy900)
        Isi(
            "Laporan Anda sudah diterima validator. Anda akan diberi tahu jika disetujui atau perlu revisi.",
            ukuran = 13,
            warna = Ink600,
        )
        tiket?.let { t ->
            Kartu(modifier = Modifier.fillMaxWidth()) {
                Isi(t.nomor, ukuran = 12, warna = Blue600, tebal = true)
                Isi(t.ringkasan, ukuran = 15, warna = Navy900, tebal = true)
                Spacer(Modifier.height(10.dp))
                BarisKv("Temuan lapangan", if (hasil == HASIL_HOAKS) "Hoaks" else "Benar")
                BarisKv("Bukti", if (jumlahBerkas > 0) "$jumlahBerkas berkas" else "Tanpa bukti")
                BarisKv("Satuan", t.satuan)
                BarisKv("Batas respons", waktuSingkat(t.batas))
            }
        }
        // E-flyer hanya boleh dibuka Humas (Piket Fungsi).
        if (hasil == HASIL_HOAKS && "hoaks.klarifikasi" in akun.hak) {
            KartuEFlyer(api, id)
        }
        Kartu(modifier = Modifier.fillMaxWidth()) {
            Isi("PROGRES", ukuran = 11, warna = Ink600, tebal = true)
            Spacer(Modifier.height(10.dp))
            // Setelah dikirim, tiket berada di tahap Validasi.
            LangkahProgres(tahap = 2)
        }
        Spacer(Modifier.height(8.dp))
        TombolGelap("Ke tugas", modifier = Modifier.fillMaxWidth(), onClick = selesai)
    }
}

/**
 * E-flyer klarifikasi hoaks dari server (PNG, dimuat dengan Bearer token). Server membuatnya dari klarifikasi
 * yang disimpan Humas. Bila belum ada atau akun tidak berwenang, pesan dari server ditampilkan.
 */
@Composable
private fun KartuEFlyer(api: ApiClient, id: Long) {
    val context = LocalContext.current
    var gambar by remember(id) { mutableStateOf<ImageBitmap?>(null) }
    var pesan by remember(id) { mutableStateOf<String?>(null) }
    var sedangMuat by remember(id) { mutableStateOf(true) }
    var muatUlang by remember(id) { mutableIntStateOf(0) }

    LaunchedEffect(id, muatUlang) {
        sedangMuat = true
        pesan = null
        try {
            val berkas = api.unduhFlyer(id, File(context.cacheDir, "flyer/$id.png"))
            gambar = withContext(Dispatchers.IO) {
                BitmapFactory.decodeFile(berkas.path, BitmapFactory.Options().apply { inSampleSize = 2 })
            }?.asImageBitmap()
            if (gambar == null) pesan = "E-flyer tidak bisa ditampilkan."
        } catch (e: ApiException) {
            gambar = null
            pesan = e.message
        } catch (e: Exception) {
            gambar = null
            pesan = "E-flyer belum dapat dimuat."
        } finally {
            sedangMuat = false
        }
    }

    Kartu(modifier = Modifier.fillMaxWidth()) {
        Isi("E-flyer klarifikasi", ukuran = 11, warna = Ink600, tebal = true)
        Spacer(Modifier.height(4.dp))
        Isi("E-flyer dibuat server.", ukuran = 13, warna = Ink600)
        Spacer(Modifier.height(10.dp))
        if (sedangMuat) {
            CircularProgressIndicator(color = Blue600)
        }
        gambar?.let {
            Image(
                bitmap = it,
                contentDescription = "E-flyer klarifikasi hoaks",
                contentScale = ContentScale.Fit,
                modifier = Modifier
                    .fillMaxWidth()
                    .heightIn(max = 420.dp)
                    .clip(RoundedCornerShape(10.dp)),
            )
        }
        pesan?.let {
            Isi(it, ukuran = 13, warna = Red600, tebal = true)
        }
        Spacer(Modifier.height(10.dp))
        TombolGaris("Muat ulang e-flyer", aktif = !sedangMuat) { muatUlang++ }
    }
}

/** Tab Riwayat (padanan `.m-seg` pada `Mobile-Riwayat`). */
private enum class TabRiwayat(val label: String) { SEMUA("Semua"), PROSES("Proses"), SELESAI("Selesai") }

/** Status untuk tab Proses. API menerima satu status per panggilan, jadi tiap status diminta terpisah lalu digabung. */
private val STATUS_PROSES = listOf("dalam_penanganan", "konfirmasi_lapangan", "menunggu_validasi", "dikembalikan")

/** Filter ?status= per tab. Null berarti tanpa parameter status (tab Semua). */
private fun statusRiwayat(tab: TabRiwayat): List<String?> = when (tab) {
    TabRiwayat.SEMUA -> listOf(null)
    TabRiwayat.PROSES -> STATUS_PROSES
    TabRiwayat.SELESAI -> STATUS_SELESAI
}

/** Muat halaman pertama setiap filter secara paralel. */
private suspend fun muatPertamaRiwayat(api: ApiClient, statuses: List<String?>): Map<String?, KeadaanStatus> = coroutineScope {
    statuses.map { s ->
        async {
            val halaman = api.daftarTiket(status = s, halaman = 1)
            s to KeadaanStatus(halaman.data, halaman.total, halaman.halamanSelanjutnya)
        }
    }.awaitAll().toMap()
}

/** Muat halaman berikut untuk setiap filter yang masih punya halaman, lalu gabungkan ke [keadaan]. */
private suspend fun muatBerikutRiwayat(api: ApiClient, keadaan: Map<String?, KeadaanStatus>): Map<String?, KeadaanStatus> = coroutineScope {
    val hasil = keadaan.mapNotNull { (s, lama) ->
        val berikut = lama.halamanSelanjutnya ?: return@mapNotNull null
        async {
            val halaman = api.daftarTiket(status = s, halaman = berikut)
            s to KeadaanStatus((lama.tiket + halaman.data).distinctBy { it.id }, halaman.total, halaman.halamanSelanjutnya)
        }
    }.awaitAll()
    keadaan + hasil
}

/** Riwayat: tiket per tab Semua, Proses, Selesai (padanan `Mobile-Riwayat`), dengan jumlah dan poin dari server. */
@Composable
fun LayarRiwayat(api: ApiClient, buka: (Long) -> Unit) {
    var tab by remember { mutableStateOf(TabRiwayat.SEMUA) }
    var keadaan by remember { mutableStateOf<Map<String?, KeadaanStatus>>(emptyMap()) }
    var memuatLagi by remember { mutableStateOf(false) }
    var pesan by remember { mutableStateOf<String?>(null) }
    var memuat by remember { mutableStateOf(true) }
    var poinTotal by remember { mutableStateOf<Int?>(null) }
    val scope = rememberCoroutineScope()

    // Total poin dari server (dashboard), bukan jumlah halaman yang sudah dimuat. Gagal dimuat: tampil "—".
    LaunchedEffect(Unit) {
        poinTotal = try { api.dashboard().poinResponsTotal } catch (e: Exception) { null }
    }

    // Ganti tab memulai ulang pemuatan; permintaan tab sebelumnya dibatalkan karena kunci LaunchedEffect berubah.
    LaunchedEffect(tab) {
        memuat = true
        keadaan = emptyMap()
        try {
            keadaan = muatPertamaRiwayat(api, statusRiwayat(tab))
            pesan = null
        } catch (e: ApiException) {
            pesan = e.message
        } catch (e: Exception) {
            pesan = "Riwayat belum dapat dimuat."
        } finally {
            memuat = false
        }
    }

    val statuses = statusRiwayat(tab)
    val totalTab = if (statuses.none { it in keadaan }) null else statuses.sumOf { keadaan[it]?.total ?: 0 }
    // Batas id: tiket di bawah batas ini belum termuat dari status yang masih punya halaman, jadi disembunyikan agar urutan tetap benar.
    val batas = keadaan.values
        .filter { it.halamanSelanjutnya != null }
        .mapNotNull { k -> k.tiket.minOfOrNull { it.id } }
        .maxOrNull()
    val daftar = keadaan.values
        .flatMap { it.tiket }
        .filter { batas == null || it.id >= batas }
        .distinctBy { it.id }
        .sortedByDescending { it.id }
    val adaBerikut = keadaan.values.any { it.halamanSelanjutnya != null }

    fun muatBerikut() {
        val tabSaat = tab
        scope.launch {
            memuatLagi = true
            try {
                val hasil = muatBerikutRiwayat(api, keadaan)
                if (tab == tabSaat) {
                    keadaan = hasil
                    pesan = null
                }
            } catch (e: ApiException) {
                pesan = e.message
            } catch (e: Exception) {
                pesan = "Riwayat berikutnya belum dapat dimuat."
            } finally {
                memuatLagi = false
            }
        }
    }

    Column(modifier = Modifier.fillMaxSize().background(Surface)) {
        HeaderGradien {
            Judul("Riwayat", ukuran = 20, warna = Color.White)
            Spacer(Modifier.height(4.dp))
            Isi("Semua tiket yang pernah Anda tangani", ukuran = 12, warna = Color.White.copy(alpha = 0.75f))
            Spacer(Modifier.height(16.dp))
            Row(
                horizontalArrangement = Arrangement.spacedBy(8.dp),
                modifier = Modifier.fillMaxWidth().height(IntrinsicSize.Min),
            ) {
                KotakKpi("TIKET", totalTab.tampil(), Modifier.weight(1f))
                KotakKpi("POIN", poinTotal?.toString() ?: "—", Modifier.weight(1f))
            }
        }
        Column(modifier = Modifier.weight(1f).padding(16.dp), verticalArrangement = Arrangement.spacedBy(12.dp)) {
            TabSegmen(TabRiwayat.entries.map { it.label }, tab.ordinal) { tab = TabRiwayat.entries[it] }
            pesan?.let { Isi(it, ukuran = 13, warna = Red600, tebal = true) }
            if (daftar.isEmpty() && pesan == null && !memuat) Isi("Belum ada riwayat tiket.", ukuran = 14, warna = Ink400)
            LazyColumn(verticalArrangement = Arrangement.spacedBy(10.dp)) {
                items(daftar) { t -> BarisRiwayat(t) { buka(t.id) } }
                if (adaBerikut) {
                    item {
                        TombolMuatLagi(aktif = !memuatLagi) { muatBerikut() }
                    }
                }
            }
        }
    }
}

@Composable
private fun BarisRiwayat(t: TiketRingkas, onKlik: () -> Unit) {
    val warna = warnaStatus(t.status)
    val poin = t.poin
    val teksPoin = when {
        poin == null -> "—"
        poin > 0 -> "+$poin poin"
        poin < 0 -> "$poin poin"
        else -> "0 poin"
    }
    val warnaPoin = when {
        poin == null || poin == 0 -> Ink400
        poin > 0 -> Green600
        else -> Red600
    }
    Kartu(modifier = Modifier.clickable(onClick = onKlik)) {
        Row(verticalAlignment = Alignment.Top) {
            Column(modifier = Modifier.weight(1f)) {
                Row(verticalAlignment = Alignment.CenterVertically) {
                    Box(modifier = Modifier.size(8.dp).clip(CircleShape).background(warna))
                    Spacer(Modifier.width(6.dp))
                    Isi(labelStatus(t.status), ukuran = 12, warna = Ink700, tebal = true)
                }
                Spacer(Modifier.height(4.dp))
                Isi(t.ringkasan, ukuran = 14, warna = Navy900, tebal = true)
                Spacer(Modifier.height(2.dp))
                Isi(t.nomor, ukuran = 12, warna = Ink600)
            }
            Spacer(Modifier.width(10.dp))
            Isi(teksPoin, ukuran = 13, warna = warnaPoin, tebal = true)
        }
    }
}
