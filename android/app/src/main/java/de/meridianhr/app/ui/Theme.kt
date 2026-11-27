package de.meridianhr.app.ui

import androidx.compose.foundation.isSystemInDarkTheme
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Typography
import androidx.compose.material3.darkColorScheme
import androidx.compose.material3.lightColorScheme
import androidx.compose.runtime.Composable
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.text.TextStyle
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.sp

/** Farben wie in der Weboberfläche (Meridian-Blau). */
object Brand {
    val Blue = Color(0xFF2F6BFF)
    val Green = Color(0xFF1F9D6B)
    val Amber = Color(0xFFD98B1A)
    val Red = Color(0xFFD64545)
}

private val Light = lightColorScheme(
    primary = Brand.Blue, onPrimary = Color.White,
    primaryContainer = Color(0xFFDCE6FF), onPrimaryContainer = Color(0xFF0B2A73),
    secondary = Color(0xFF5B6780), onSecondary = Color.White,
    secondaryContainer = Color(0xFFE4E9F2), onSecondaryContainer = Color(0xFF15203A),
    background = Color(0xFFF3F6FB), onBackground = Color(0xFF15203A),
    surface = Color.White, onSurface = Color(0xFF15203A),
    surfaceVariant = Color(0xFFEEF2F8), onSurfaceVariant = Color(0xFF5B6780),
    surfaceContainer = Color(0xFFF7F9FC), surfaceContainerHigh = Color(0xFFEEF2F8),
    error = Brand.Red, outline = Color(0xFFCBD3E1), outlineVariant = Color(0xFFE1E6EF),
)

private val Dark = darkColorScheme(
    primary = Color(0xFF8AA9FF), onPrimary = Color(0xFF0B2A73),
    primaryContainer = Color(0xFF1F3F99), onPrimaryContainer = Color(0xFFDCE6FF),
    secondary = Color(0xFFB4BED0), onSecondary = Color(0xFF15203A),
    secondaryContainer = Color(0xFF2A3550), onSecondaryContainer = Color(0xFFE4E9F2),
    background = Color(0xFF0E1424), onBackground = Color(0xFFE6EBF5),
    surface = Color(0xFF161E31), onSurface = Color(0xFFE6EBF5),
    surfaceVariant = Color(0xFF1E2840), onSurfaceVariant = Color(0xFFA9B4C8),
    surfaceContainer = Color(0xFF161E31), surfaceContainerHigh = Color(0xFF1E2840),
    error = Color(0xFFFF8A8A), outline = Color(0xFF3A4766), outlineVariant = Color(0xFF2A3550),
)

private val Type = Typography(
    headlineMedium = TextStyle(fontSize = 26.sp, fontWeight = FontWeight.Bold, lineHeight = 32.sp),
    titleLarge = TextStyle(fontSize = 20.sp, fontWeight = FontWeight.SemiBold, lineHeight = 26.sp),
    titleMedium = TextStyle(fontSize = 16.sp, fontWeight = FontWeight.SemiBold, lineHeight = 22.sp),
)

@Composable
fun MeridianTheme(dark: Boolean = isSystemInDarkTheme(), content: @Composable () -> Unit) {
    MaterialTheme(colorScheme = if (dark) Dark else Light, typography = Type, content = content)
}
