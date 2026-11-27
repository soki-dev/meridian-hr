package de.meridianhr.app.ui

import java.text.NumberFormat
import java.time.Instant
import java.time.LocalDate
import java.time.ZoneId
import java.time.format.DateTimeFormatter
import java.time.format.FormatStyle
import java.util.Currency
import java.util.Locale

/** Anzeigeformate (deutsch: 24 h, Komma, Euro). */
object Format {
    private val timeFmt = DateTimeFormatter.ofPattern("HH:mm")

    fun time(iso: String, zone: ZoneId = ZoneId.systemDefault()): String =
        runCatching { Instant.parse(iso).atZone(zone).format(timeFmt) }.getOrDefault("–")

    fun date(ymd: String, locale: Locale = Locale.getDefault()): String =
        runCatching { LocalDate.parse(ymd).format(DateTimeFormatter.ofLocalizedDate(FormatStyle.MEDIUM).withLocale(locale)) }.getOrDefault(ymd)

    fun period(start: String, end: String, locale: Locale = Locale.getDefault()): String =
        if (start == end) date(start, locale) else date(start, locale) + " – " + date(end, locale)

    /** 450 → „7:30 h“ */
    fun minutes(m: Int): String = "%d:%02d h".format(m / 60, m % 60)

    fun money(v: Double, locale: Locale = Locale.GERMANY): String =
        NumberFormat.getCurrencyInstance(locale).apply { currency = Currency.getInstance("EUR") }.format(v)

    /** 2.5 → „2,5“, 3.0 → „3“ */
    fun days(d: Double, locale: Locale = Locale.getDefault()): String =
        if (d % 1.0 == 0.0) d.toInt().toString() else String.format(locale, "%.1f", d)

    /** Betrag aus Eingabe „89,90“ oder „89.90“ */
    fun parseAmount(s: String): Double? = s.trim().replace(" ", "").replace("€", "").let {
        val norm = if (it.contains(',') && it.contains('.')) it.replace(".", "").replace(',', '.') else it.replace(',', '.')
        norm.toDoubleOrNull()?.takeIf { v -> v > 0 && v < 1_000_000 }
    }
}
