package id.senlert.app.ui

import android.content.Context
import android.content.Intent
import android.graphics.BitmapFactory
import androidx.compose.foundation.Image
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.clickable
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.ImageBitmap
import androidx.compose.ui.graphics.asImageBitmap
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.platform.LocalUriHandler
import androidx.compose.ui.unit.dp
import androidx.core.content.FileProvider
import id.senlert.app.data.ApiClient
import id.senlert.app.data.Bukti
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.launch
import kotlinx.coroutines.withContext
import java.io.File

/** Tautan hanya dibuka bila berskema http atau https. */
@Composable
fun TautanAman(tautan: String?) {
    if (tautan == null || !(tautan.startsWith("https://") || tautan.startsWith("http://"))) return
    val pembuka = LocalUriHandler.current
    Isi(tautan, ukuran = 13, warna = Blue600, tebal = true, modifier = Modifier.clickable { pembuka.openUri(tautan) })
}

/** Foto ditampilkan langsung; video dan dokumen PDF dibuka dengan aplikasi luar lewat FileProvider. */
@Composable
fun BuktiBerkas(idTiket: Long, bukti: Bukti, api: ApiClient) {
    // Bukti tautan tidak punya berkas; sha256 hanya terisi untuk berkas yang diunggah.
    if (bukti.jenis != "foto" && bukti.jenis != "video" && !(bukti.jenis == "dokumen" && bukti.sha256 != null)) return

    val context = LocalContext.current
    val scope = rememberCoroutineScope()
    val akhiran = when (bukti.jenis) { "video" -> "mp4"; "dokumen" -> "pdf"; else -> "jpg" }
    val tujuan = File(context.cacheDir, "bukti/${bukti.id}.$akhiran")
    var gambar by remember(bukti.id) { mutableStateOf<ImageBitmap?>(null) }
    var pesan by remember(bukti.id) { mutableStateOf<String?>(null) }

    if (bukti.jenis != "foto") {
        val video = bukti.jenis == "video"
        TombolGaris(if (video) "Putar video" else "Buka dokumen") {
            scope.launch {
                runCatching { api.unduhBukti(idTiket, bukti, tujuan) }
                    .onSuccess { berkas ->
                        if (!bukaBerkas(context, berkas, if (video) "video/mp4" else "application/pdf")) {
                            pesan = "Tidak ada aplikasi untuk membuka berkas ini."
                        }
                    }
                    .onFailure { pesan = it.message ?: "Berkas gagal dimuat." }
            }
        }
    } else {
        LaunchedEffect(bukti.id) {
            runCatching {
                val berkas = api.unduhBukti(idTiket, bukti, tujuan)
                withContext(Dispatchers.IO) { BitmapFactory.decodeFile(berkas.path) }
            }.onSuccess { bmp ->
                gambar = bmp?.asImageBitmap()
                if (bmp == null) pesan = "Foto tidak bisa ditampilkan."
            }.onFailure { pesan = it.message ?: "Foto gagal dimuat." }
        }
        gambar?.let {
            Image(
                bitmap = it,
                contentDescription = "Bukti foto",
                contentScale = ContentScale.Fit,
                modifier = Modifier
                    .fillMaxWidth()
                    .heightIn(max = 320.dp)
                    .clip(RoundedCornerShape(10.dp)),
            )
        }
    }

    pesan?.let { Isi(it, ukuran = 12, warna = Red600, tebal = true) }
    Spacer(Modifier.height(6.dp))
}

private fun bukaBerkas(context: Context, berkas: File, jenisIsi: String): Boolean {
    val uri = FileProvider.getUriForFile(context, "${context.packageName}.fileprovider", berkas)
    val niat = Intent(Intent.ACTION_VIEW)
        .setDataAndType(uri, jenisIsi)
        .addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION)
    return runCatching { context.startActivity(niat) }.isSuccess
}
