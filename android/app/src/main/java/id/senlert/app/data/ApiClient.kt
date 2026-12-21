package id.senlert.app.data

import id.senlert.app.BuildConfig
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.flow.MutableSharedFlow
import kotlinx.coroutines.flow.SharedFlow
import kotlinx.coroutines.flow.asSharedFlow
import kotlinx.coroutines.withContext
import okhttp3.MediaType.Companion.toMediaType
import okhttp3.MediaType.Companion.toMediaTypeOrNull
import okhttp3.MultipartBody
import okhttp3.OkHttpClient
import okhttp3.Request
import okhttp3.RequestBody
import okhttp3.RequestBody.Companion.asRequestBody
import okhttp3.RequestBody.Companion.toRequestBody
import org.json.JSONArray
import org.json.JSONObject
import java.io.File
import java.net.URLEncoder
import java.util.concurrent.TimeUnit

class ApiException(val kode: Int, pesan: String) : Exception(pesan)

/** Klien REST untuk API SENLERT (routes/api.php). Token tidak pernah dicatat ke log. */
class ApiClient(private val sesi: SimpanSesi) {
    private val http = OkHttpClient.Builder()
        .connectTimeout(15, TimeUnit.SECONDS)
        .readTimeout(30, TimeUnit.SECONDS)
        .build()

    private val _sesiHabis = MutableSharedFlow<Unit>(extraBufferCapacity = 1)

    /** Terpancar saat server menjawab 401 untuk sesi yang tersimpan. Token sudah dihapus; UI kembali ke layar masuk. */
    val sesiHabis: SharedFlow<Unit> = _sesiHabis.asSharedFlow()

    /** Langkah 1 masuk. Bila server meminta OTP, token belum diterbitkan dan langkah dilanjutkan dengan [verifikasiOtp]. */
    suspend fun masuk(login: String, kataSandi: String): HasilMasuk = withContext(Dispatchers.IO) {
        val tubuh = JSONObject().put("login", login).put("password", kataSandi)
        val json = kirim("POST", "login", tubuh.toString().toRequestBody(JSON))
        if (json.optBoolean("butuh_otp", false)) {
            HasilMasuk.PerluOtp(json.getString("tantangan"))
        } else {
            HasilMasuk.Berhasil(simpanSesi(json))
        }
    }

    /** Langkah 2 masuk: kode OTP. Kode salah dijawab 422 dengan pesan dari server. */
    suspend fun verifikasiOtp(tantangan: String, kode: String): Akun = withContext(Dispatchers.IO) {
        val tubuh = JSONObject().put("tantangan", tantangan).put("kode", kode.trim())
        simpanSesi(kirim("POST", "login/verifikasi", tubuh.toString().toRequestBody(JSON)))
    }

    suspend fun akunSaya(): Akun = withContext(Dispatchers.IO) {
        val json = kirim("GET", "me")
        akunDari(
            json.getJSONObject("pengguna"),
            json.optBoolean("harus_ganti_sandi"),
            json.optInt("poin_bulan_ini"),
        )
    }

    suspend fun gantiKataSandi(lama: String, baru: String) = withContext(Dispatchers.IO) {
        val tubuh = JSONObject().put("kata_sandi_lama", lama).put("kata_sandi_baru", baru)
        kirim("POST", "ganti-kata-sandi", tubuh.toString().toRequestBody(JSON))
        Unit
    }

    suspend fun keluar() = withContext(Dispatchers.IO) {
        runCatching { kirim("POST", "logout") }
        sesi.hapus()
    }

    suspend fun peta(): List<PetaSatuan> = withContext(Dispatchers.IO) {
        val data = kirimArray("GET", "peta")
        List(data.length()) { i ->
            val o = data.getJSONObject(i)
            PetaSatuan(
                id = o.getLong("id"),
                nama = o.getString("nama"),
                lintang = o.getDouble("lintang"),
                bujur = o.getDouble("bujur"),
                isu = o.optInt("isu"),
                tiketBuka = o.optInt("tiket_buka"),
                tiketLewat = o.optInt("tiket_lewat"),
                bingkai = o.optJSONArray("bingkai")?.takeIf { it.length() == 4 }?.let { b -> List(4) { b.getDouble(it) } },
            )
        }
    }

    /**
     * Satu halaman daftar tiket dalam cakupan pengguna (paginator Laravel, 20 tiket per halaman).
     * [status] opsional, mis. "tertangani"; [halaman] dimulai dari 1.
     */
    suspend fun daftarTiket(status: String? = null, halaman: Int = 1): HalamanTiket = withContext(Dispatchers.IO) {
        val parameter = buildList {
            if (status != null) add("status=" + URLEncoder.encode(status, "UTF-8"))
            add("page=$halaman")
        }.joinToString("&")
        val json = kirim("GET", "tiket?$parameter")
        val data = json.getJSONArray("data")
        HalamanTiket(
            data = List(data.length()) { i -> tiketRingkas(data.getJSONObject(i)) },
            halamanSaatIni = json.optInt("current_page", halaman),
            halamanTerakhir = json.optInt("last_page", halaman),
            total = json.optInt("total", data.length()),
        )
    }

    suspend fun detailTiket(id: Long): TiketDetail = withContext(Dispatchers.IO) {
        val t = kirim("GET", "tiket/$id")
        TiketDetail(
            id = t.getLong("id"),
            nomor = t.getString("nomor"),
            ringkasan = t.getString("ringkasan"),
            status = t.getString("status"),
            satuan = t.optJSONObject("satuan_tujuan")?.optString("nama") ?: "",
            urgensi = t.getString("tingkat_urgensi"),
            wilayah = t.optStringOrNull("wilayah_teks"),
            rekomendasi = t.optStringOrNull("rekomendasi_awal"),
            dibuatPada = t.optStringOrNull("created_at"),
            batas = t.optStringOrNull("sla_batas_at"),
            poin = if (t.isNull("poin_respons")) null else t.getInt("poin_respons"),
            picId = if (t.isNull("pic_pengguna_id")) null else t.getLong("pic_pengguna_id"),
            log = objekList(t.optJSONArray("status_log")) { o ->
                LogStatus(o.optStringOrNull("dari"), o.getString("ke"), o.getString("waktu"), o.optStringOrNull("catatan"))
            },
            komentar = objekList(t.optJSONArray("komentar")) { o ->
                Komentar(o.getString("isi"), o.getString("waktu"), o.getLong("pengguna_id"))
            },
            bukti = objekList(t.optJSONArray("bukti")) { o ->
                Bukti(o.getLong("id"), o.getString("jenis"), o.optStringOrNull("tautan"), o.optStringOrNull("sha256"), o.getString("waktu"),
                    o.optStringOrNull("tahap") ?: "respons", o.optStringOrNull("tindakan"))
            },
            sumber = objekList(t.optJSONObject("isu")?.optJSONArray("sumber")) { o ->
                SumberKonten(o.getString("platform"), o.getString("teks"), o.optStringOrNull("tautan"))
            },
            hasilCek = objekList(t.optJSONArray("hasil_cek")) { o -> o.getString("hasil") },
            fungsi = t.optStringOrNull("fungsi"),
            perintah = objekList(t.optJSONArray("perintah")) { o ->
                val fungsi = o.getString("fungsi")
                PerintahFungsi(
                    id = o.getLong("id"),
                    fungsi = fungsi,
                    fungsiLabel = o.optStringOrNull("fungsi_label") ?: labelFungsi(fungsi),
                    instruksi = o.optString("instruksi"),
                    dibuatPada = o.optStringOrNull("dibuat_pada"),
                    selesaiPada = o.optStringOrNull("selesai_pada"),
                )
            },
            hak = teks(t.optJSONArray("hak")),
            poinPenyelesaian = if (t.isNull("poin_penyelesaian")) null else t.optInt("poin_penyelesaian"),
            jenisTindakan = t.optJSONObject("jenis_tindakan")?.let { o -> o.keys().asSequence().map { it to o.getString(it) }.toList() } ?: emptyList(),
            daftarFungsi = objekList(t.optJSONArray("daftar_fungsi")) { o ->
                FungsiPolres(o.getString("kode"), o.getString("label"), o.getString("keterangan"))
            }.ifEmpty { FUNGSI_POLRES },
        )
    }

    /** PiketSpkt (R5) atau Supervisor (R4) menetapkan fungsi penanganan tiket. Server menjawab 403 atau 422 dengan pesan. */
    suspend fun tetapkanFungsi(id: Long, fungsi: String) = withContext(Dispatchers.IO) {
        val tubuh = JSONObject().put("fungsi", fungsi)
        kirim("POST", "tiket/$id/fungsi", tubuh.toString().toRequestBody(JSON))
        Unit
    }

    /** PiketPolres (R6) meneruskan perintah ke satu fungsi. Hanya untuk tiket yang belum tertangani. */
    suspend fun perintahkanFungsi(id: Long, fungsi: String, instruksi: String) = withContext(Dispatchers.IO) {
        val tubuh = JSONObject().put("fungsi", fungsi).put("instruksi", instruksi)
        kirim("POST", "tiket/$id/perintah", tubuh.toString().toRequestBody(JSON))
        Unit
    }

    /** PIC tiket atau PicPolsek menandai perintah selesai. */
    suspend fun tandaiPerintahSelesai(tiketId: Long, perintahId: Long) = withContext(Dispatchers.IO) {
        kirim("POST", "tiket/$tiketId/perintah/$perintahId/selesai")
        Unit
    }

    /** Unduh berkas foto atau video bukti ke [tujuan] (cache). Tidak diunduh ulang bila sudah ada. */
    suspend fun unduhBukti(id: Long, bukti: Bukti, tujuan: File): File = withContext(Dispatchers.IO) {
        if (tujuan.exists() && tujuan.length() > 0) return@withContext tujuan
        tujuan.parentFile?.mkdirs()

        val token = sesi.token()
        val permintaan = Request.Builder()
            .url(BuildConfig.API_BASE + "tiket/$id/bukti/${bukti.id}/berkas")
        token?.let { permintaan.header("Authorization", "Bearer $it") }

        val sementara = File(tujuan.path + ".part")
        http.newCall(permintaan.build()).execute().use { respons ->
            if (!respons.isSuccessful) {
                periksaSesi(respons.code, token)
                throw ApiException(respons.code, "Berkas bukti tidak bisa dimuat (${respons.code}).")
            }
            val tubuh = respons.body ?: throw ApiException(respons.code, "Berkas bukti kosong.")
            sementara.outputStream().use { keluar -> tubuh.byteStream().copyTo(keluar) }
        }
        sementara.renameTo(tujuan)
        tujuan
    }

    suspend fun ubahStatus(id: Long, ke: String, catatan: String? = null) = withContext(Dispatchers.IO) {
        val tubuh = JSONObject().put("ke", ke)
        if (catatan != null) tubuh.put("catatan", catatan)
        kirim("POST", "tiket/$id/status", tubuh.toString().toRequestBody(JSON))
        Unit
    }

    suspend fun teruskanPiket(id: Long) = withContext(Dispatchers.IO) {
        kirim("POST", "tiket/$id/teruskan-piket", "{}".toRequestBody(JSON))
        Unit
    }

    suspend fun komentar(id: Long, isi: String) = withContext(Dispatchers.IO) {
        kirim("POST", "tiket/$id/komentar", JSONObject().put("isi", isi).toString().toRequestBody(JSON))
        Unit
    }

    /** PIC menerima tiket yang ditugaskan kepadanya. Server mencatat komentar penerimaan; status tidak berubah. */
    suspend fun terimaTiket(id: Long) = withContext(Dispatchers.IO) {
        kirim("POST", "tiket/$id/terima")
        Unit
    }

    /**
     * Unduh e-flyer klarifikasi (PNG) ke [tujuan] dengan Bearer token. Selalu diunduh ulang, karena klarifikasi
     * Humas bisa berubah sebelum dikirim. Server menjawab 403 untuk selain Humas dan 404 bila belum ada klarifikasi.
     */
    suspend fun unduhFlyer(id: Long, tujuan: File): File = withContext(Dispatchers.IO) {
        tujuan.parentFile?.mkdirs()

        val token = sesi.token()
        val permintaan = Request.Builder()
            .url(BuildConfig.API_BASE + "hoaks/$id/flyer.png")
        token?.let { permintaan.header("Authorization", "Bearer $it") }

        val sementara = File(tujuan.path + ".part")
        http.newCall(permintaan.build()).execute().use { respons ->
            if (!respons.isSuccessful) {
                periksaSesi(respons.code, token)
                val pesan = runCatching { JSONObject(respons.body?.string().orEmpty()).optString("message") }.getOrNull()
                    ?.takeIf { it.isNotBlank() } ?: "E-flyer belum dapat dimuat (${respons.code})."
                throw ApiException(respons.code, pesan)
            }
            val tubuh = respons.body ?: throw ApiException(respons.code, "E-flyer kosong.")
            sementara.outputStream().use { keluar -> tubuh.byteStream().copyTo(keluar) }
        }
        sementara.renameTo(tujuan)
        tujuan
    }

    /** Hasil cek lapangan. Server hanya menerima "benar" atau "hoax". Setiap pemanggilan menambah satu baris (append-only). */
    suspend fun hasilCek(id: Long, hasil: String) = withContext(Dispatchers.IO) {
        kirim("POST", "tiket/$id/hasil-cek", JSONObject().put("hasil", hasil).toString().toRequestBody(JSON))
        Unit
    }

    /**
     * Unggah foto (JPEG, "foto") atau video (MP4, "video") dari kamera sebagai bukti tiket.
     * Batas 10 MB sesuai server; berkas yang lebih besar ditolak sebelum dikirim.
     */
    suspend fun unggahBerkas(
        id: Long,
        berkas: File,
        jenis: String,
        tahap: String = "respons",
        tindakan: String? = null,
        tautan: String? = null,
    ) = withContext(Dispatchers.IO) {
        val mime = when (jenis) {
            "foto" -> "image/jpeg"
            "video" -> "video/mp4"
            else -> throw IllegalArgumentException("Jenis bukti tidak dikenal.")
        }
        if (berkas.length() > BATAS_BERKAS) {
            throw ApiException(413, "Berkas lebih dari 10 MB. Ambil ulang dengan kualitas lebih rendah.")
        }
        val tubuh = MultipartBody.Builder()
            .setType(MultipartBody.FORM)
            .addFormDataPart("jenis", jenis)
            .addFormDataPart("tahap", tahap)
            .apply {
                if (tindakan != null) addFormDataPart("tindakan", tindakan)
                if (tautan != null) addFormDataPart("tautan", tautan)
            }
            .addFormDataPart("berkas", berkas.name, berkas.asRequestBody(mime.toMediaType()))
            .build()
        kirim("POST", "tiket/$id/bukti-berkas", tubuh)
        Unit
    }

    suspend fun notifikasi(): List<Notifikasi> = withContext(Dispatchers.IO) {
        val data = kirim("GET", "notifikasi").getJSONArray("data")
        List(data.length()) { i ->
            val o = data.getJSONObject(i)
            val d = o.getJSONObject("data")
            Notifikasi(
                id = o.getString("id"),
                judul = d.optString("judul"),
                pesan = d.optString("pesan"),
                dibaca = !o.isNull("read_at"),
                waktu = o.getString("created_at"),
            )
        }
    }

    suspend fun tandaiBaca(id: String) = withContext(Dispatchers.IO) {
        kirim("POST", "notifikasi/$id/baca")
        Unit
    }

    suspend fun isuKritis(): List<IsuRingkas> = withContext(Dispatchers.IO) {
        val data = kirim("GET", "isu?level=kritis").getJSONArray("data")
        List(data.length()) { i ->
            val o = data.getJSONObject(i)
            IsuRingkas(
                id = o.getLong("id"),
                ringkasan = o.getString("ringkasan"),
                level = o.getString("level"),
                skor = o.optDouble("skor"),
                topik = o.optJSONObject("kata_kunci")?.optStringOrNull("topik"),
                verifikasi = o.getString("status_verifikasi"),
                lonjakan = !o.isNull("anomali_pada"),
            )
        }
    }

    suspend fun dashboard(): Dashboard = withContext(Dispatchers.IO) {
        val d = kirim("GET", "dashboard")
        val ew = d.getJSONObject("early_warning")
        val level = ew.getJSONObject("per_level")
        val tiket = d.getJSONObject("tiket")
        val analitik = d.getJSONObject("analitik")
        Dashboard(
            kritis = level.optInt("kritis"),
            tinggi = level.optInt("tinggi"),
            lonjakan = ew.optInt("lonjakan"),
            totalTiket = tiket.optInt("total"),
            dalamProses = tiket.optInt("dalam_proses"),
            melewatiSla = tiket.optInt("melewati_sla"),
            tertangani = tiket.optInt("tertangani"),
            perStatus = angka(tiket.opt("per_status")),
            poinRataRata = tiket.optDouble("poin_respons_rata2"),
            poinResponsTotal = tiket.optInt("poin_respons_total"),
            sentimen = angka(analitik.opt("sentimen")),
            topik = angka(analitik.opt("topik_utama")),
        )
    }

    private fun simpanSesi(json: JSONObject): Akun {
        sesi.simpanToken(json.getString("token"))
        return akunDari(json.getJSONObject("pengguna"), json.optBoolean("harus_ganti_sandi"))
    }

    private fun kirim(metode: String, jalur: String, tubuh: RequestBody? = null): JSONObject {
        val isi = kirimTeks(metode, jalur, tubuh)
        return if (isi.isBlank()) JSONObject() else JSONObject(isi)
    }

    /** Respons berupa array JSON langsung (tanpa pembungkus "data"). */
    private fun kirimArray(metode: String, jalur: String): JSONArray = JSONArray(kirimTeks(metode, jalur, null))

    private fun kirimTeks(metode: String, jalur: String, tubuh: RequestBody? = null): String {
        val token = sesi.token()
        val permintaan = Request.Builder()
            .url(BuildConfig.API_BASE + jalur)
            .header("Accept", "application/json")
            .method(metode, tubuh ?: if (metode == "GET") null else ByteArray(0).toRequestBody(null))
        token?.let { permintaan.header("Authorization", "Bearer $it") }

        http.newCall(permintaan.build()).execute().use { respons ->
            val isi = respons.body?.string().orEmpty()
            if (!respons.isSuccessful) {
                periksaSesi(respons.code, token)
                val pesan = runCatching { JSONObject(isi).optString("message") }.getOrNull()
                    ?.takeIf { it.isNotBlank() } ?: "Permintaan gagal (${respons.code})."
                throw ApiException(respons.code, pesan)
            }
            return isi
        }
    }

    /** 401 pada permintaan yang membawa token: sesi tidak berlaku lagi, hapus token dan minta layar masuk. */
    private fun periksaSesi(kode: Int, tokenDikirim: String?) {
        if (kode == 401 && tokenDikirim != null) {
            sesi.hapus()
            _sesiHabis.tryEmit(Unit)
        }
    }

    private fun tiketRingkas(o: JSONObject) = TiketRingkas(
        id = o.getLong("id"),
        nomor = o.getString("nomor"),
        ringkasan = o.getString("ringkasan"),
        status = o.getString("status"),
        urgensi = o.optString("tingkat_urgensi", "sedang"),
        satuan = o.optJSONObject("satuan_tujuan")?.optString("nama") ?: "",
        dibuatPada = o.optStringOrNull("created_at"),
        batas = o.optStringOrNull("sla_batas_at"),
        poin = if (o.isNull("poin_respons")) null else o.getInt("poin_respons"),
        picId = if (o.isNull("pic_pengguna_id")) null else o.getLong("pic_pengguna_id"),
    )

    private fun akunDari(p: JSONObject, harusGanti: Boolean, poinBulanIni: Int = 0): Akun {
        val peran = objekList(p.optJSONArray("peran")) { o ->
            PeranAkun(o.getString("kode"), o.getString("nama"), o.getLong("cakupan_satuan_id"))
        }
        val satuanNama = p.optJSONObject("satuan")?.optStringOrNull("nama")
        return Akun(
            id = p.getLong("id"),
            nama = p.getString("nama"),
            satuanId = p.optLong("satuan_id"),
            peran = peran,
            harusGantiSandi = harusGanti,
            poinBulanIni = poinBulanIni,
            satuanNama = satuanNama,
            hak = teks(p.optJSONArray("hak")),
        )
    }

    private fun teks(daftar: org.json.JSONArray?): Set<String> =
        if (daftar == null) emptySet() else (0 until daftar.length()).map { daftar.getString(it) }.toSet()

    /** Map angka dari objek JSON. Array kosong dari PHP (`[]`) dibaca sebagai map kosong. */
    private fun angka(o: Any?): Map<String, Int> = when (o) {
        is JSONObject -> o.keys().asSequence().associateWith { o.optInt(it) }
        else -> emptyMap()
    }

    private fun JSONObject.optStringOrNull(kunci: String): String? =
        if (isNull(kunci)) null else optString(kunci).takeIf { it.isNotEmpty() }

    private fun <T> objekList(larik: JSONArray?, ambil: (JSONObject) -> T): List<T> {
        if (larik == null) return emptyList()
        return List(larik.length()) { i -> ambil(larik.getJSONObject(i)) }
    }

    private companion object {
        val JSON = "application/json; charset=utf-8".toMediaTypeOrNull()
        /** Sama dengan batas server: 10 MB (10240 KB). */
        const val BATAS_BERKAS = 10L * 1024 * 1024
    }
}
