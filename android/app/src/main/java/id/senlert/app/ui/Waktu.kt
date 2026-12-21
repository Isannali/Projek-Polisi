package id.senlert.app.ui

import java.time.Duration
import java.time.Instant
import java.time.OffsetDateTime
import java.time.ZoneId
import java.time.format.DateTimeFormatter
import java.util.Locale

private val zonaWib: ZoneId = ZoneId.of("Asia/Jakarta")

/** Membaca waktu ISO dari API. Mengembalikan null bila format tidak dikenali. */
fun bacaWaktu(teks: String?): Instant? {
    if (teks.isNullOrBlank()) return null
    return runCatching { Instant.parse(teks) }
        .recoverCatching { OffsetDateTime.parse(teks).toInstant() }
        .getOrNull()
}

/** Batas peringatan merah pada SLA, dalam persen progres. */
const val AMBANG_PERINGATAN_SLA = 80

/**
 * Tampilan SLA: [teks] sisa waktu ("x j y m" atau "Lewat y m"), [lewat] bila batas sudah terlewat,
 * dan [progres] 0..100 (null bila tanggal pembuatan kosong atau tidak valid).
 */
data class SisaSla(val teks: String, val lewat: Boolean, val progres: Int?) {
    val peringatan: Boolean get() = lewat || (progres ?: 0) >= AMBANG_PERINGATAN_SLA
}

/**
 * Progres SLA = (sekarang - dibuat) / (batas - dibuat), dijepit ke 0..100.
 * Null bila salah satu tanggal kosong atau tidak valid, atau batas tidak setelah waktu pembuatan.
 */
fun progresSla(batas: String?, dibuat: String?, sekarang: Instant = Instant.now()): Int? {
    val akhir = bacaWaktu(batas) ?: return null
    val awal = bacaWaktu(dibuat) ?: return null
    val total = Duration.between(awal, akhir).toMillis()
    if (total <= 0L) return null
    val berjalan = Duration.between(awal, sekarang).toMillis()
    return (berjalan * 100L / total).coerceIn(0L, 100L).toInt()
}

/** Sisa waktu SLA untuk tampilan. Null bila batas kosong atau tidak valid. */
fun sisaSla(batas: String?, dibuat: String?, sekarang: Instant = Instant.now()): SisaSla? {
    val akhir = bacaWaktu(batas) ?: return null
    val sisa = Duration.between(sekarang, akhir)
    val teks = if (sisa.isNegative) {
        val lewat = -sisa.toMinutes()
        "Lewat ${lewat / 60} j ${lewat % 60} m"
    } else {
        "${sisa.toHours()} j ${sisa.toMinutes() % 60} m"
    }
    return SisaSla(teks, lewat = sisa.isNegative, progres = progresSla(batas, dibuat, sekarang))
}

/** Waktu singkat untuk tampilan (WIB). */
fun waktuSingkat(teks: String?): String {
    val t = bacaWaktu(teks) ?: return "-"
    return DateTimeFormatter.ofPattern("d MMM, HH.mm", Locale("id", "ID")).withZone(zonaWib).format(t)
}

fun tanggalHariIni(): String =
    DateTimeFormatter.ofPattern("EEE, d MMM yyyy · HH.mm 'WIB'", Locale("id", "ID")).withZone(zonaWib).format(Instant.now())

/** True bila waktu ISO jatuh pada hari kemarin (WIB). */
fun kemarinWib(teks: String?): Boolean {
    val t = bacaWaktu(teks) ?: return false
    return t.atZone(zonaWib).toLocalDate() == java.time.LocalDate.now(zonaWib).minusDays(1)
}

/** True bila waktu ISO jatuh pada hari ini (WIB). */
fun hariIniWib(teks: String?): Boolean {
    val t = bacaWaktu(teks) ?: return false
    return t.atZone(zonaWib).toLocalDate() == java.time.LocalDate.now(zonaWib)
}
