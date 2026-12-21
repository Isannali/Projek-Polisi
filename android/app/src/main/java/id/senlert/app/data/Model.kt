package id.senlert.app.data

data class PeranAkun(val kode: String, val nama: String, val cakupanSatuanId: Long)

data class Akun(
    val id: Long,
    val nama: String,
    val satuanId: Long,
    val peran: List<PeranAkun>,
    val harusGantiSandi: Boolean,
    /** Poin respons bulan ini dari GET /api/me (poin_bulan_ini). */
    val poinBulanIni: Int = 0,
    /** Nama satuan dari pengguna.satuan.nama; null bila server belum mengirim field ini. */
    val satuanNama: String? = null,
    /** Hak akses yang berlaku menurut server. */
    val hak: Set<String> = emptySet(),
) {
    val isPimpinan: Boolean get() = peran.any { it.kode == "R10" || it.kode == "R3" }
    fun punya(kode: String): Boolean = peran.any { it.kode == kode }
}

/** Hasil langkah pertama masuk: langsung berhasil, atau server meminta kode OTP dengan [tantangan]. */
sealed interface HasilMasuk {
    data class Berhasil(val akun: Akun) : HasilMasuk
    data class PerluOtp(val tantangan: String) : HasilMasuk
}

data class TiketRingkas(
    val id: Long,
    val nomor: String,
    val ringkasan: String,
    val status: String,
    val urgensi: String,
    val satuan: String,
    val dibuatPada: String?,
    val batas: String?,
    val poin: Int?,
    val picId: Long?,
)

/** Satu halaman daftar tiket dari paginator Laravel (GET /api/tiket). */
data class HalamanTiket(
    val data: List<TiketRingkas>,
    val halamanSaatIni: Int,
    val halamanTerakhir: Int,
    val total: Int,
) {
    /** Nomor halaman berikut, atau null bila ini halaman terakhir. */
    val halamanSelanjutnya: Int? get() = if (halamanSaatIni < halamanTerakhir) halamanSaatIni + 1 else null
}

data class LogStatus(val dari: String?, val ke: String, val waktu: String, val catatan: String?)

data class Komentar(val isi: String, val waktu: String, val penggunaId: Long)

data class Bukti(
    val id: Long,
    val jenis: String,
    val tautan: String?,
    val sha256: String?,
    val waktu: String,
    /** "respons" atau "penyelesaian". */
    val tahap: String = "respons",
    val tindakan: String? = null,
)

data class SumberKonten(val platform: String, val teks: String, val tautan: String?)

/** Perintah PiketPolres ke satu fungsi (GET /api/tiket/{id} → perintah). [selesaiPada] null berarti belum selesai. */
data class PerintahFungsi(
    val id: Long,
    val fungsi: String,
    val fungsiLabel: String,
    val instruksi: String,
    val dibuatPada: String?,
    val selesaiPada: String?,
)

/** Fungsi penanganan Polres. [kode] sama dengan nilai enum di server. */
data class FungsiPolres(val kode: String, val label: String, val keterangan: String)

/** Fungsi Polres yang dapat ditetapkan untuk tiket atau dituju oleh perintah. */
val FUNGSI_POLRES: List<FungsiPolres> = listOf(
    FungsiPolres("itwasda_propam", "ITWASDA & PROPAM", "Pelanggaran personel"),
    FungsiPolres("ditreskrim_sus_um", "DITRESKRIMUM", "Tindak pidana umum"),
    FungsiPolres("ditreskrimsus", "DITRESKRIMSUS", "Tindak pidana khusus"),
    FungsiPolres("intelkam", "DITINTELKAM", "Konflik sosial"),
    FungsiPolres("ditlantas", "DITLANTAS", "Kamseltibcarlantas"),
    FungsiPolres("ditsamapta", "DITSAMAPTA", "Permintaan pengaturan, penjagaan, dan patroli"),
    FungsiPolres("ditresnarkoba", "DITRESNARKOBA", "Narkoba"),
    FungsiPolres("bidhumas", "BIDHUMAS", "Klarifikasi dan publikasi"),
)

/** Label fungsi Polres; kode yang tidak dikenal ditampilkan apa adanya. */
fun labelFungsi(kode: String): String = FUNGSI_POLRES.firstOrNull { it.kode == kode }?.label ?: kode

data class TiketDetail(
    val id: Long,
    val nomor: String,
    val ringkasan: String,
    val status: String,
    val satuan: String,
    val urgensi: String,
    val wilayah: String?,
    val rekomendasi: String?,
    val dibuatPada: String?,
    val batas: String?,
    val poin: Int?,
    val picId: Long?,
    val log: List<LogStatus>,
    val komentar: List<Komentar>,
    val bukti: List<Bukti>,
    val sumber: List<SumberKonten>,
    val hasilCek: List<String>,
    /** Fungsi penanganan yang ditetapkan PiketSpkt/Supervisor; null bila belum ditetapkan. */
    val fungsi: String?,
    val perintah: List<PerintahFungsi>,
    /** Hak pengguna terhadap tiket ini menurut server; menentukan tombol yang tampil. */
    val hak: Set<String> = emptySet(),
    val poinPenyelesaian: Int? = null,
    /** Pasangan kode dan nama jenis tindakan untuk bukti penyelesaian. */
    val jenisTindakan: List<Pair<String, String>> = emptyList(),
    /** Fungsi dengan nama sesuai tingkat satuan tiket. */
    val daftarFungsi: List<FungsiPolres> = FUNGSI_POLRES,
) {
    fun boleh(kode: String): Boolean = kode in hak
}

data class Notifikasi(val id: String, val judul: String, val pesan: String, val dibaca: Boolean, val waktu: String)

data class IsuRingkas(
    val id: Long,
    val ringkasan: String,
    val level: String,
    val skor: Double,
    val topik: String?,
    val verifikasi: String,
    val lonjakan: Boolean,
)

data class Dashboard(
    val kritis: Int,
    val tinggi: Int,
    val lonjakan: Int,
    val totalTiket: Int,
    val dalamProses: Int,
    val melewatiSla: Int,
    val tertangani: Int,
    val perStatus: Map<String, Int>,
    val poinRataRata: Double,
    /** Jumlah poin respons tiket dalam cakupan pengguna, dari server (tiket tertangani). */
    val poinResponsTotal: Int,
    val sentimen: Map<String, Int>,
    val topik: Map<String, Int>,
)

/** Label status tiket (PRD bagian 6). */
fun labelStatus(kode: String): String = when (kode) {
    "baru" -> "Baru"
    "terkirim" -> "Terkirim"
    "dalam_penanganan" -> "Dalam Penanganan"
    "konfirmasi_lapangan" -> "Konfirmasi Lapangan"
    "menunggu_validasi" -> "Menunggu Validasi"
    "dikembalikan" -> "Dikembalikan"
    "tertangani" -> "Tertangani"
    else -> kode
}

/** Label peran (PRD bagian 4). */
fun labelPeran(kode: String): String = when (kode) {
    "R1" -> "Mabes Polri"
    "R2" -> "Operator Pemantau"
    "R3" -> "Command Center"
    "R4" -> "Supervisor"
    "R5" -> "Piket SPKT"
    "R6" -> "Piket Polres"
    "R7" -> "Piket Fungsi"
    "R8" -> "Penanganan Personil Polsek"
    "R9" -> "Validator"
    "R10" -> "Pimpinan"
    else -> kode
}

/** Urutan status untuk progres: Terkirim → Penanganan → Validasi → Selesai. */
fun tahapProgres(status: String): Int = when (status) {
    "baru", "terkirim" -> 0
    "dalam_penanganan", "konfirmasi_lapangan", "dikembalikan" -> 1
    "menunggu_validasi" -> 2
    "tertangani" -> 3
    else -> 0
}

/** Satuan untuk penanda peta (padanan endpoint GET /api/peta). */
data class PetaSatuan(
    val id: Long,
    val nama: String,
    val lintang: Double,
    val bujur: Double,
    val isu: Int,
    val tiketBuka: Int,
    val tiketLewat: Int,
    /** Wilayah Polda [selatan, barat, utara, timur]; server hanya mengisinya bila cakupan akun tepat satu Polda. */
    val bingkai: List<Double>? = null,
)
