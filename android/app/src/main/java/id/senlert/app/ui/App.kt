package id.senlert.app.ui

import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import id.senlert.app.R
import id.senlert.app.data.Akun
import id.senlert.app.data.ApiClient
import id.senlert.app.data.ApiException
import id.senlert.app.data.SimpanSesi
import kotlinx.coroutines.delay
import kotlinx.coroutines.launch

/** Akar aplikasi: masuk, ganti kata sandi wajib, lalu navigasi per peran. */
@Composable
fun SenlertApp(sesi: SimpanSesi, api: ApiClient) {
    var akun by remember { mutableStateOf<Akun?>(null) }
    var memuat by remember { mutableStateOf(true) }
    val scope = rememberCoroutineScope()

    LaunchedEffect(Unit) {
        akun = if (sesi.token() != null) {
            try {
                api.akunSaya()
            } catch (e: ApiException) {
                if (e.kode == 401) sesi.hapus()
                null
            } catch (e: Exception) {
                // Offline atau sinyal lemah: token tetap disimpan agar sesi tidak hilang.
                null
            }
        } else null
        memuat = false
    }

    // Server menjawab 401 di tengah sesi: token sudah dihapus, kembali ke layar masuk.
    LaunchedEffect(Unit) {
        api.sesiHabis.collect { akun = null }
    }

    val sekarang = akun
    when {
        memuat -> LayarMemuat()
        sekarang == null -> LayarMasuk(api) { masuk ->
            akun = masuk
            // Jawaban masuk belum membawa poin_bulan_ini; ambil dari /api/me. Bila gagal, data masuk tetap dipakai.
            scope.launch {
                try {
                    akun = api.akunSaya()
                } catch (e: Exception) {
                    // Biarkan akun dari jawaban masuk.
                }
            }
        }
        sekarang.harusGantiSandi -> LayarGantiSandi(api, selesai = { akun = sekarang.copy(harusGantiSandi = false) }, bisaBatal = false, batal = {})
        else -> UtamaLayar(api, sekarang, keluar = { akun = null })
    }
}

@Composable
fun UtamaLayar(api: ApiClient, akun: Akun, keluar: () -> Unit) {
    var terpilih by remember { mutableIntStateOf(0) }
    var tiketTerbuka by remember { mutableStateOf<Long?>(null) }
    var belumDibaca by remember { mutableIntStateOf(0) }

    LaunchedEffect(akun.id) {
        while (true) {
            try { belumDibaca = api.notifikasi().count { !it.dibaca } } catch (_: Exception) {}
            delay(60_000)
        }
    }

    // Dua set navigasi: pimpinan (Ringkasan, Alarm, Tiket, Profil) dan petugas (Tugas, Peta, Notifikasi, Profil).
    val navPimpinan = listOf(ItemNav("Ringkasan", R.drawable.ic_grid), ItemNav("Alarm", R.drawable.ic_bell), ItemNav("Tiket", R.drawable.ic_ticket), ItemNav("Profil", R.drawable.ic_user))
    val navPetugas = listOf(ItemNav("Tugas", R.drawable.ic_ticket), ItemNav("Peta", R.drawable.ic_map_pin), ItemNav("Notifikasi", R.drawable.ic_bell), ItemNav("Riwayat", R.drawable.ic_doc), ItemNav("Profil", R.drawable.ic_user))
    val nav = if (akun.isPimpinan) navPimpinan else navPetugas

    Column(modifier = Modifier.fillMaxSize()) {
        Box(modifier = Modifier.weight(1f)) {
            val terbuka = tiketTerbuka
            val label = nav[terpilih].teks
            when {
                terbuka != null -> LayarDetail(api, akun, terbuka) { tiketTerbuka = null }
                label == "Ringkasan" -> LayarRingkasan(api, akun, belumDibaca)
                label == "Alarm" -> LayarAlarm(api, akun)
                label == "Tiket" || label == "Tugas" -> LayarTugas(api, akun, { tiketTerbuka = it }, belumDibaca) { terpilih = nav.indexOfFirst { it.teks == "Notifikasi" }.coerceAtLeast(0) }
                label == "Peta" -> LayarPeta(api) { tiketTerbuka = it }
                label == "Notifikasi" -> LayarNotifikasi(api) { belumDibaca = it }
                label == "Riwayat" -> LayarRiwayat(api) { tiketTerbuka = it }
                label == "Profil" -> LayarProfil(
                    api,
                    akun,
                    keluar,
                    // Pintasan "Riwayat tiket" di Profil hanya muncul bila petugas punya tab Riwayat.
                    bukaRiwayat = if (nav.any { it.teks == "Riwayat" }) {
                        { terpilih = nav.indexOfFirst { it.teks == "Riwayat" } }
                    } else null,
                )
            }
        }
        // Detail tiket punya aksi sendiri di bawah layar (padanan `Mobile-Detail`), jadi navigasi disembunyikan.
        if (tiketTerbuka == null) {
            NavBawah(nav, terpilih) { terpilih = it; tiketTerbuka = null }
        }
    }
}
