package id.senlert.app.ui

import androidx.compose.foundation.Image
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.ColumnScope
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.statusBarsPadding
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.BasicTextField
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.foundation.verticalScroll
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.text.TextStyle
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.input.PasswordVisualTransformation
import androidx.compose.ui.text.input.VisualTransformation
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import id.senlert.app.R
import id.senlert.app.data.Akun
import id.senlert.app.data.ApiClient
import id.senlert.app.data.ApiException
import id.senlert.app.data.HasilMasuk
import kotlinx.coroutines.launch

@Composable
fun LayarMemuat() {
    Box(modifier = Modifier.fillMaxSize().background(GradasiTech), contentAlignment = Alignment.Center) {
        CircularProgressIndicator(color = Gold300)
    }
}

/** Kolom isian gaya gelap (padanan `.m-field-ghost`). */
@Composable
private fun IsianGelap(
    label: String,
    nilai: String,
    onUbah: (String) -> Unit,
    jenis: KeyboardType = KeyboardType.Text,
    sandi: Boolean = false,
) {
    Column(modifier = Modifier.fillMaxWidth().padding(bottom = 14.dp)) {
        Isi(label, ukuran = 12, warna = Color.White.copy(alpha = 0.8f), tebal = true)
        Spacer(Modifier.height(6.dp))
        Box(
            modifier = Modifier
                .fillMaxWidth()
                .clip(RoundedCornerShape(12.dp))
                .border(1.dp, Color.White.copy(alpha = 0.35f), RoundedCornerShape(12.dp))
                .padding(horizontal = 14.dp, vertical = 12.dp),
        ) {
            BasicTextField(
                value = nilai,
                onValueChange = onUbah,
                singleLine = true,
                keyboardOptions = KeyboardOptions(keyboardType = if (sandi) KeyboardType.Password else jenis),
                textStyle = TextStyle(color = Color.White, fontSize = 16.sp, fontFamily = InterKeluarga),
                visualTransformation = if (sandi) PasswordVisualTransformation() else VisualTransformation.None,
                modifier = Modifier.fillMaxWidth(),
            )
        }
    }
}

/**
 * Masuk PIC (padanan `Mobile-Login`). Bila server meminta OTP, layar yang sama menampilkan langkah kode.
 * [saatMasuk] dipanggil setelah token tersimpan.
 */
@Composable
fun LayarMasuk(api: ApiClient, saatMasuk: (Akun) -> Unit) {
    val scope = rememberCoroutineScope()
    var login by remember { mutableStateOf("") }
    var kataSandi by remember { mutableStateOf("") }
    // Tantangan OTP hanya disimpan di memori layar; tidak dicatat dan tidak disimpan ke perangkat.
    var tantangan by remember { mutableStateOf<String?>(null) }
    var kode by remember { mutableStateOf("") }
    var pesan by remember { mutableStateOf<String?>(null) }
    var sibuk by remember { mutableStateOf(false) }
    val tantanganAktif = tantangan

    LatarFoto {
        Spacer(Modifier.height(28.dp))
        Row(verticalAlignment = Alignment.CenterVertically) {
            Image(painterResource(R.drawable.logo_senlert), null, Modifier.size(44.dp))
            Spacer(Modifier.width(10.dp))
            Judul("SENLERT", ukuran = 20, warna = Color.White)
        }
        Spacer(Modifier.height(28.dp))
        if (tantanganAktif == null) {
            Judul("Aplikasi Penanganan Personil\nPolres & SPKT", ukuran = 28, warna = Color.White)
            Spacer(Modifier.height(6.dp))
            Isi("Terima tugas, pantau SLA, dan kirim bukti penanganan dari lapangan.", ukuran = 14, warna = Color.White.copy(alpha = 0.8f))
            Spacer(Modifier.height(24.dp))
            IsianGelap("NRP", login, { login = it })
            IsianGelap("Kata sandi", kataSandi, { kataSandi = it }, sandi = true)
        } else {
            Judul("Verifikasi kode", ukuran = 28, warna = Color.White)
            Spacer(Modifier.height(6.dp))
            Isi("Masukkan kode verifikasi yang Anda terima.", ukuran = 14, warna = Color.White.copy(alpha = 0.8f))
            Spacer(Modifier.height(24.dp))
            IsianGelap("Kode verifikasi", kode, { kode = it }, jenis = KeyboardType.Number)
        }

        pesan?.let {
            Isi(it, ukuran = 13, warna = RedTerang, tebal = true)
            Spacer(Modifier.height(10.dp))
        }
        Spacer(Modifier.height(6.dp))

        val siap = if (tantanganAktif == null) login.isNotBlank() && kataSandi.isNotBlank() else kode.isNotBlank()
        TombolEmas(
            teks = when {
                sibuk -> "Memproses…"
                tantanganAktif == null -> "Masuk"
                else -> "Verifikasi"
            },
            aktif = !sibuk && siap,
        ) {
            sibuk = true
            pesan = null
            scope.launch {
                try {
                    if (tantanganAktif == null) {
                        when (val hasil = api.masuk(login.trim(), kataSandi)) {
                            is HasilMasuk.Berhasil -> saatMasuk(hasil.akun)
                            is HasilMasuk.PerluOtp -> {
                                kataSandi = ""
                                tantangan = hasil.tantangan
                            }
                        }
                    } else {
                        saatMasuk(api.verifikasiOtp(tantanganAktif, kode))
                    }
                } catch (e: ApiException) {
                    pesan = e.message
                } catch (e: Exception) {
                    pesan = "Tidak dapat terhubung ke server."
                } finally {
                    sibuk = false
                }
            }
        }

        if (tantanganAktif != null) {
            Spacer(Modifier.height(16.dp))
            Isi(
                "← Ganti akun",
                ukuran = 13,
                warna = Color.White,
                tebal = true,
                modifier = Modifier.clickable {
                    tantangan = null
                    kode = ""
                    pesan = null
                },
            )
        }
    }
}

@Composable
fun LayarGantiSandi(api: ApiClient, selesai: () -> Unit, bisaBatal: Boolean, batal: () -> Unit) {
    val scope = rememberCoroutineScope()
    var lama by remember { mutableStateOf("") }
    var baru by remember { mutableStateOf("") }
    var pesan by remember { mutableStateOf<String?>(null) }
    var sibuk by remember { mutableStateOf(false) }

    Column(modifier = Modifier.fillMaxSize().background(Surface)) {
        HeaderGradien {
            if (bisaBatal) {
                Isi("← Kembali", ukuran = 13, warna = Color.White.copy(alpha = 0.8f), tebal = true, modifier = Modifier.clickable(onClick = batal))
                Spacer(Modifier.height(14.dp))
            }
            Judul("Ganti kata sandi", ukuran = 24, warna = Color.White)
            Spacer(Modifier.height(4.dp))
            Isi("Kata sandi baru minimal 10 karakter.", ukuran = 13, warna = Color.White.copy(alpha = 0.75f))
        }
        Column(modifier = Modifier.padding(16.dp).verticalScroll(rememberScrollState()), verticalArrangement = Arrangement.spacedBy(12.dp)) {
            Kartu {
                Isi("Kata sandi saat ini", ukuran = 12, warna = Ink400, tebal = true)
                BasicTextField(
                    value = lama,
                    onValueChange = { lama = it },
                    singleLine = true,
                    textStyle = TextStyle(color = Ink900, fontSize = 16.sp, fontFamily = InterKeluarga),
                    visualTransformation = PasswordVisualTransformation(),
                    modifier = Modifier.fillMaxWidth().padding(top = 6.dp),
                )
            }
            Kartu {
                Isi("Kata sandi baru", ukuran = 12, warna = Ink400, tebal = true)
                BasicTextField(
                    value = baru,
                    onValueChange = { baru = it },
                    singleLine = true,
                    textStyle = TextStyle(color = Ink900, fontSize = 16.sp, fontFamily = InterKeluarga),
                    visualTransformation = PasswordVisualTransformation(),
                    modifier = Modifier.fillMaxWidth().padding(top = 6.dp),
                )
            }
            pesan?.let { Isi(it, ukuran = 13, warna = Red600, tebal = true) }
            TombolGelap("Simpan kata sandi", aktif = !sibuk && lama.isNotBlank() && baru.length >= 10) {
                sibuk = true
                scope.launch {
                    try {
                        api.gantiKataSandi(lama, baru)
                        selesai()
                    } catch (e: ApiException) {
                        pesan = e.message
                    } catch (e: Exception) {
                        pesan = "Tidak dapat terhubung ke server."
                    } finally {
                        sibuk = false
                    }
                }
            }
        }
    }
}

/** Latar foto untuk layar masuk (padanan `Mobile-Login`): foto kegiatan dengan lapisan gelap. */
@Composable
private fun LatarFoto(isi: @Composable ColumnScope.() -> Unit) {
    Box(modifier = Modifier.fillMaxSize()) {
        Image(
            painter = painterResource(R.drawable.bg_masuk),
            contentDescription = null,
            contentScale = ContentScale.Crop,
            modifier = Modifier.fillMaxSize(),
        )
        Box(
            modifier = Modifier.fillMaxSize().background(
                Brush.verticalGradient(listOf(Navy950.copy(alpha = 0.55f), Navy900.copy(alpha = 0.85f), Blue600.copy(alpha = 0.92f))),
            ),
        )
        Column(modifier = Modifier.fillMaxSize().statusBarsPadding().padding(24.dp), content = isi)
    }
}
