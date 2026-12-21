@file:OptIn(androidx.compose.ui.text.ExperimentalTextApi::class)
package id.senlert.app.ui

import androidx.compose.foundation.Canvas
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxHeight
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.IntrinsicSize
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.statusBarsPadding
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.material3.lightColorScheme
import androidx.compose.material3.Typography
import androidx.compose.runtime.Composable
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.Path
import androidx.compose.ui.graphics.StrokeCap
import androidx.compose.ui.graphics.StrokeJoin
import androidx.compose.ui.graphics.drawscope.Stroke
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.text.TextStyle
import androidx.compose.ui.text.font.Font
import androidx.compose.ui.text.font.FontFamily
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.font.FontVariation
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.Dp
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import id.senlert.app.R
import androidx.compose.foundation.layout.ColumnScope

// Token dari prototipe (assets/css/tokens.css).
val Navy950 = Color(0xFF061024)
val Navy900 = Color(0xFF0A1B3D)
val Navy800 = Color(0xFF0F2A5C)
val Blue700 = Color(0xFF114685)
val Blue600 = Color(0xFF1657A8)
val Blue500 = Color(0xFF2170D6)
val Blue400 = Color(0xFF4A94E8)
val Blue100 = Color(0xFFE5F0FD)
val Red700 = Color(0xFF9C1420)
val Red600 = Color(0xFFC3202E)
val Red500 = Color(0xFFE2303F)
val Gold600 = Color(0xFFA9792C)
val Gold500 = Color(0xFFC99A3E)
val Gold300 = Color(0xFFE6C879)
val Green600 = Color(0xFF1B8A53)
val Green500 = Color(0xFF23A862)
val Amber600 = Color(0xFFB9790F)
val Amber500 = Color(0xFFDC9A1F)
val Surface = Color(0xFFF3F6FB)
val SurfaceAlt = Color(0xFFE8EDF6)
val Line200 = Color(0xFFD8E0EC)
val Line100 = Color(0xFFE9EEF6)
val Ink900 = Color(0xFF0E1726)
val Ink700 = Color(0xFF2B3850)
val Ink600 = Color(0xFF475569)
val Ink400 = Color(0xFF8694A8)
// Token tambahan untuk badge resmi dan teks di atas latar gelap (DESIGN_GUIDE 2.3).
val GoldLatar = Color(0xFFFFF4DF)
val GoldTeks = Color(0xFF8A5A10)
val RedTerang = Color(0xFFF3B3B8)
// Latar badge urgensi dan pilihan Hoaks (DESIGN_GUIDE 2.3).
val RedLatar = Color(0xFFFDE9E9)
val OrangeLatar = Color(0xFFFDF0E3)
val OrangeTeks = Color(0xFFA85314)
val AmberLatar = Color(0xFFFDF6DF)
val GreenLatar = Color(0xFFE6F7EE)

val GradasiNavy = Brush.linearGradient(listOf(Navy950, Navy900, Blue700))
val GradasiTech = Brush.linearGradient(listOf(Navy950, Blue700, Blue500, Blue400))
val GradasiEmas = Brush.linearGradient(listOf(Gold600, Gold300))
val GradasiBiru = Brush.linearGradient(listOf(Blue700, Blue500))
val GradasiHijau = Brush.linearGradient(listOf(Green600, Green500))
val GradasiMerah = Brush.linearGradient(listOf(Red600, Red600))

/** Warna titik dan tepi kartu per status tiket (DESIGN_GUIDE 2.4). Lewat SLA memakai merah di pemanggil. */
fun warnaStatus(status: String): Color = when (status) {
    "baru", "terkirim" -> Blue500
    "dalam_penanganan", "konfirmasi_lapangan" -> Amber500
    "dikembalikan" -> Red600
    "menunggu_validasi" -> Navy800
    "tertangani" -> Green500
    else -> Blue600
}

private fun varian(berat: Int) = Font(
    R.font.inter_variable,
    weight = FontWeight(berat),
    variationSettings = FontVariation.Settings(FontVariation.weight(berat)),
)

private fun varianSora(berat: Int) = Font(
    R.font.sora_variable,
    weight = FontWeight(berat),
    variationSettings = FontVariation.Settings(FontVariation.weight(berat)),
)

val InterKeluarga = FontFamily(varian(400), varian(500), varian(600), varian(700))
val SoraKeluarga = FontFamily(varianSora(500), varianSora(600), varianSora(700))

private val tipografi = Typography(
    bodyLarge = TextStyle(fontFamily = InterKeluarga, fontSize = 16.sp),
    bodyMedium = TextStyle(fontFamily = InterKeluarga, fontSize = 14.sp),
    bodySmall = TextStyle(fontFamily = InterKeluarga, fontSize = 12.sp),
    labelLarge = TextStyle(fontFamily = InterKeluarga, fontWeight = FontWeight.SemiBold, fontSize = 14.sp),
    titleLarge = TextStyle(fontFamily = SoraKeluarga, fontWeight = FontWeight.SemiBold, fontSize = 22.sp),
    titleMedium = TextStyle(fontFamily = SoraKeluarga, fontWeight = FontWeight.SemiBold, fontSize = 18.sp),
)

private val skema = lightColorScheme(
    primary = Blue600,
    onPrimary = Color.White,
    secondary = Gold500,
    background = Surface,
    surface = Color.White,
    onSurface = Ink900,
    onBackground = Ink900,
    error = Red600,
)

@Composable
fun SenlertTema(isi: @Composable () -> Unit) {
    MaterialTheme(colorScheme = skema, typography = tipografi, content = isi)
}

/** Judul bergaya Sora. */
@Composable
fun Judul(teks: String, ukuran: Int = 22, warna: Color = Navy900, modifier: Modifier = Modifier) {
    Text(
        teks,
        color = warna,
        fontFamily = SoraKeluarga,
        fontWeight = FontWeight.SemiBold,
        fontSize = ukuran.sp,
        modifier = modifier,
    )
}

/** Teks isi bergaya Inter. */
@Composable
fun Isi(teks: String, ukuran: Int = 14, warna: Color = Ink700, tebal: Boolean = false, modifier: Modifier = Modifier) {
    Text(
        teks,
        color = warna,
        fontFamily = InterKeluarga,
        fontWeight = if (tebal) FontWeight.SemiBold else FontWeight.Normal,
        fontSize = ukuran.sp,
        modifier = modifier,
    )
}

@Composable
fun Ikon(id: Int, warna: Color, ukuran: Dp = 22.dp) {
    Icon(
        painter = painterResource(id),
        contentDescription = null,
        tint = warna,
        modifier = Modifier.width(ukuran).height(ukuran),
    )
}

/** Header gradien navy dengan teks putih (padanan `.m-header` dan `.m-detail-hero`). */
@Composable
fun HeaderGradien(isi: @Composable ColumnScope.() -> Unit) {
    Column(
        modifier = Modifier
            .fillMaxWidth()
            .clip(RoundedCornerShape(bottomStart = 20.dp, bottomEnd = 20.dp))
            .background(GradasiNavy),
    ) {
        Column(
            modifier = Modifier
                .fillMaxWidth()
                .statusBarsPadding()
                .padding(start = 20.dp, end = 20.dp, top = 12.dp, bottom = 26.dp),
            content = isi,
        )
        GarisBendera()
    }
}

/** Garis bendera tipis (merah, putih, merah) di tepi header dan navigasi bawah (panduan bagian 2.2). */
@Composable
fun GarisBendera() {
    Box(
        modifier = Modifier
            .fillMaxWidth()
            .height(3.dp)
            .background(
                Brush.horizontalGradient(
                    colorStops = arrayOf(
                        0f to Red600, 0.32f to Red600,
                        0.32f to Color.White, 0.68f to Color.White,
                        0.68f to Red600, 1f to Red600,
                    ),
                ),
            ),
    )
}

/** Kartu putih dengan garis tipis (padanan `.card`). */
@Composable
fun Kartu(modifier: Modifier = Modifier, aksen: Color? = null, isi: @Composable ColumnScope.() -> Unit) {
    Row(
        modifier = modifier
            .fillMaxWidth()
            .height(IntrinsicSize.Min)
            .clip(RoundedCornerShape(14.dp))
            .background(Color.White)
            .border(1.dp, Line100, RoundedCornerShape(14.dp)),
    ) {
        if (aksen != null) {
            Box(Modifier.width(4.dp).fillMaxHeight().background(aksen))
        }
        Column(modifier = Modifier.weight(1f).padding(16.dp), content = isi)
    }
}

/** Pil status atau urgensi (padanan `.badge`). */
@Composable
fun Lencana(teks: String, latar: Color, warna: Color, modifier: Modifier = Modifier) {
    Row(
        modifier = modifier
            .clip(RoundedCornerShape(999.dp))
            .background(latar)
            .padding(horizontal = 10.dp, vertical = 4.dp),
        verticalAlignment = Alignment.CenterVertically,
    ) {
        Text(teks, color = warna, fontFamily = InterKeluarga, fontWeight = FontWeight.SemiBold, fontSize = 12.sp)
    }
}

@Composable
fun LencanaUrgensi(urgensi: String) {
    val (latar, warna, label) = when (urgensi) {
        "kritis" -> Triple(RedLatar, Red700, "Kritis")
        "tinggi" -> Triple(OrangeLatar, OrangeTeks, "Tinggi")
        "sedang" -> Triple(AmberLatar, Amber600, "Sedang")
        else -> Triple(GreenLatar, Green600, "Rendah")
    }
    Lencana(label, latar, warna)
}

/** Bar progres SLA (padanan `.m-bar`): trek `surface-alt`, isi gradasi biru, merah bila peringatan. */
@Composable
fun BarSla(persen: Float, peringatan: Boolean = false, modifier: Modifier = Modifier) {
    Box(
        modifier = modifier
            .fillMaxWidth()
            .height(6.dp)
            .clip(RoundedCornerShape(999.dp))
            .background(SurfaceAlt),
    ) {
        Box(
            modifier = Modifier
                .fillMaxWidth(persen.coerceIn(0f, 1f))
                .height(6.dp)
                .clip(RoundedCornerShape(999.dp))
                .background(if (peringatan) GradasiMerah else GradasiBiru),
        )
    }
}

/** Bar progres SLA dengan angka "NN%" di sebelahnya. [progres] sudah dijepit 0..100. */
@Composable
fun BarSlaPersen(progres: Int, peringatan: Boolean) {
    Row(verticalAlignment = Alignment.CenterVertically, modifier = Modifier.fillMaxWidth()) {
        BarSla(progres / 100f, peringatan, modifier = Modifier.weight(1f))
        Spacer(Modifier.width(8.dp))
        Isi("$progres%", ukuran = 12, warna = if (peringatan) Red600 else Ink900, tebal = true)
    }
}

/** Kotak KPI (padanan `.m-kpi`): garis emas di atas, label kapital 11 sp, angka Sora. */
@Composable
fun KotakKpi(label: String, nilai: String, modifier: Modifier = Modifier, catatan: String? = null, catatanBaik: Boolean = true) {
    Column(
        modifier = modifier
            .clip(RoundedCornerShape(14.dp))
            .background(Color.White)
            .border(1.dp, Line100, RoundedCornerShape(14.dp)),
    ) {
        Box(Modifier.fillMaxWidth().height(3.dp).background(Gold500))
        Column(modifier = Modifier.padding(horizontal = 12.dp, vertical = 10.dp)) {
            Isi(label, ukuran = 11, warna = Ink600, tebal = true)
            Spacer(Modifier.height(4.dp))
            Judul(nilai, ukuran = 22, warna = Navy900)
            catatan?.let {
                Isi(it, ukuran = 11, warna = if (catatanBaik) Green600 else Red600, tebal = true)
            }
        }
    }
}

/** Langkah progres (padanan `.m-steps`): selesai hijau dengan centang, langkah berjalan bercincin emas. */
@Composable
fun LangkahProgres(tahap: Int, modifier: Modifier = Modifier) {
    val label = listOf("Terkirim", "Penanganan", "Validasi", "Selesai")
    Box(modifier = modifier.fillMaxWidth()) {
        // Garis penghubung di belakang lingkaran; pusat lingkaran pertama dan terakhir berada di 12,5% dan 87,5%.
        Box(
            Modifier
                .align(Alignment.TopCenter)
                .padding(top = 9.dp)
                .fillMaxWidth(0.75f)
                .height(2.dp)
                .background(Line200),
        )
        Row(modifier = Modifier.fillMaxWidth()) {
            label.forEachIndexed { i, teks ->
                val selesai = i < tahap || (tahap >= 3 && i == 3)
                val berjalan = !selesai && i == tahap
                Column(horizontalAlignment = Alignment.CenterHorizontally, modifier = Modifier.weight(1f)) {
                    Box(
                        modifier = Modifier
                            .size(20.dp)
                            .clip(CircleShape)
                            .background(if (selesai) Green500 else Color.White)
                            .border(
                                2.dp,
                                when {
                                    selesai -> Green500
                                    berjalan -> Gold500
                                    else -> Line200
                                },
                                CircleShape,
                            ),
                        contentAlignment = Alignment.Center,
                    ) {
                        if (selesai) {
                            Canvas(Modifier.size(20.dp)) {
                                val centang = Path().apply {
                                    moveTo(size.width * 0.28f, size.height * 0.52f)
                                    lineTo(size.width * 0.44f, size.height * 0.68f)
                                    lineTo(size.width * 0.72f, size.height * 0.36f)
                                }
                                drawPath(
                                    centang,
                                    Color.White,
                                    style = Stroke(width = 2.dp.toPx(), cap = StrokeCap.Round, join = StrokeJoin.Round),
                                )
                            }
                        }
                    }
                    Spacer(Modifier.height(6.dp))
                    Isi(
                        teks,
                        ukuran = 11,
                        warna = if (selesai || berjalan) Navy900 else Ink600,
                        tebal = selesai || berjalan,
                    )
                }
            }
        }
    }
}

/** Tab segmen (padanan `.m-seg`). */
@Composable
fun TabSegmen(pilihan: List<String>, terpilih: Int, onPilih: (Int) -> Unit) {
    Row(
        modifier = Modifier
            .fillMaxWidth()
            .clip(RoundedCornerShape(12.dp))
            .background(SurfaceAlt)
            .padding(4.dp),
    ) {
        pilihan.forEachIndexed { i, teks ->
            val aktif = i == terpilih
            Box(
                modifier = Modifier
                    .weight(1f)
                    .clip(RoundedCornerShape(9.dp))
                    .background(if (aktif) Color.White else Color.Transparent)
                    .clickable(onClick = { onPilih(i) })
                    .heightIn(min = 44.dp),
                contentAlignment = Alignment.Center,
            ) {
                Text(
                    teks,
                    color = if (aktif) Navy900 else Ink600,
                    fontFamily = InterKeluarga,
                    fontWeight = if (aktif) FontWeight.SemiBold else FontWeight.Medium,
                    fontSize = 13.sp,
                    textAlign = TextAlign.Center,
                )
            }
        }
    }
}

/** Tombol emas utama (padanan `.btn-primary`). */
@Composable
fun TombolEmas(teks: String, modifier: Modifier = Modifier, aktif: Boolean = true, onClick: () -> Unit) {
    Box(
        modifier = modifier
            .fillMaxWidth()
            .height(50.dp)
            .clip(RoundedCornerShape(999.dp))
            .background(if (aktif) GradasiEmas else Brush.linearGradient(listOf(Line200, Line200)))
            .clickable(enabled = aktif, onClick = onClick),
        contentAlignment = Alignment.Center,
    ) {
        Text(teks, color = if (aktif) Navy950 else Ink400, fontFamily = InterKeluarga, fontWeight = FontWeight.SemiBold, fontSize = 15.sp)
    }
}

/** Tombol biru gelap (padanan `.btn-dark`). */
@Composable
fun TombolGelap(teks: String, modifier: Modifier = Modifier, aktif: Boolean = true, onClick: () -> Unit) {
    Box(
        modifier = modifier
            .fillMaxWidth()
            .height(46.dp)
            .clip(RoundedCornerShape(999.dp))
            .background(if (aktif) Navy900 else Line200)
            .clickable(enabled = aktif, onClick = onClick),
        contentAlignment = Alignment.Center,
    ) {
        Text(teks, color = Color.White, fontFamily = InterKeluarga, fontWeight = FontWeight.SemiBold, fontSize = 14.sp)
    }
}

/** Tombol garis (padanan `.btn-ghost`). */
@Composable
fun TombolGaris(teks: String, modifier: Modifier = Modifier, aktif: Boolean = true, onClick: () -> Unit) {
    Box(
        modifier = modifier
            .fillMaxWidth()
            .height(46.dp)
            .clip(RoundedCornerShape(999.dp))
            .border(1.dp, Line200, RoundedCornerShape(999.dp))
            .background(Color.White)
            .clickable(enabled = aktif, onClick = onClick),
        contentAlignment = Alignment.Center,
    ) {
        Text(teks, color = if (aktif) Blue700 else Ink400, fontFamily = InterKeluarga, fontWeight = FontWeight.SemiBold, fontSize = 14.sp)
    }
}

data class ItemNav(val teks: String, val ikon: Int)

/** Navigasi bawah (padanan `.m-bottom-nav`). */
@Composable
fun NavBawah(item: List<ItemNav>, terpilih: Int, onPilih: (Int) -> Unit) {
    Row(
        modifier = Modifier
            .fillMaxWidth()
            .background(Brush.horizontalGradient(listOf(Color(0xFF15285F), Color(0xFF244FA4))))
            .navigationBarsPadding()
            .padding(vertical = 6.dp),
    ) {
        item.forEachIndexed { i, n ->
            val aktif = i == terpilih
            Column(
                modifier = Modifier
                    .weight(1f)
                    .padding(horizontal = 3.dp)
                    .clip(RoundedCornerShape(9.dp))
                    .background(if (aktif) Color.White.copy(alpha = .13f) else Color.Transparent)
                    .clickable { onPilih(i) }
                    .heightIn(min = 44.dp)
                    .padding(vertical = 4.dp),
                horizontalAlignment = Alignment.CenterHorizontally,
            ) {
                Ikon(n.ikon, Color.White, 20.dp)
                Spacer(Modifier.height(2.dp))
                Text(
                    n.teks,
                    color = Color.White,
                    fontFamily = InterKeluarga,
                    fontWeight = if (aktif) FontWeight.SemiBold else FontWeight.Normal,
                    fontSize = 11.sp,
                )
            }
        }
    }
}

/** Baris kunci-nilai dengan garis pemisah tipis (padanan `.m-detail-row`). */
@Composable
fun BarisKv(kunci: String, nilai: String) {
    Column(modifier = Modifier.fillMaxWidth()) {
        Row(
            modifier = Modifier
                .fillMaxWidth()
                .padding(vertical = 8.dp),
        ) {
            // Nilai rata kanan seperti `.m-detail-row` (kunci kiri, nilai kanan).
            Isi(kunci, ukuran = 13, warna = Ink600, modifier = Modifier.weight(1f))
            Text(
                nilai,
                color = Ink900,
                fontFamily = InterKeluarga,
                fontWeight = FontWeight.SemiBold,
                fontSize = 13.sp,
                textAlign = TextAlign.End,
                modifier = Modifier.weight(1f),
            )
        }
        Box(Modifier.fillMaxWidth().height(1.dp).background(Line100))
    }
}

/** Bingkai layar dengan gradien (padanan `.m-login`). */
@Composable
fun LatarTech(isi: @Composable ColumnScope.() -> Unit) {
    Column(
        modifier = Modifier
            .fillMaxSize()
            .background(GradasiTech)
            .statusBarsPadding()
            .padding(24.dp),
        content = isi,
    )
}
