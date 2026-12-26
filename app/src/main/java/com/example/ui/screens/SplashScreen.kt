package com.example.ui.screens

import android.view.HapticFeedbackConstants
import androidx.compose.animation.core.Animatable
import androidx.compose.animation.core.FastOutSlowInEasing
import androidx.compose.animation.core.LinearEasing
import androidx.compose.animation.core.RepeatMode
import androidx.compose.animation.core.Spring
import androidx.compose.animation.core.animateFloat
import androidx.compose.animation.core.infiniteRepeatable
import androidx.compose.animation.core.rememberInfiniteTransition
import androidx.compose.animation.core.spring
import androidx.compose.animation.core.tween
import androidx.compose.foundation.BorderStroke
import androidx.compose.foundation.Canvas
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.interaction.MutableInteractionSource
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.WindowInsets
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.offset
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.safeDrawing
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.windowInsetsPadding
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.rounded.Refresh
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Surface
import androidx.compose.material3.Text
import androidx.compose.material3.ripple
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.alpha
import androidx.compose.ui.draw.clip
import androidx.compose.ui.draw.rotate
import androidx.compose.ui.draw.scale
import androidx.compose.ui.draw.shadow
import androidx.compose.ui.geometry.Offset
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.Path
import androidx.compose.ui.graphics.StrokeCap
import androidx.compose.ui.graphics.drawscope.Stroke
import androidx.compose.ui.graphics.drawscope.rotate
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.platform.LocalInspectionMode
import androidx.compose.ui.platform.LocalView
import androidx.compose.ui.platform.testTag
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.text.TextStyle
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.IntOffset
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import coil.compose.AsyncImage
import com.example.R
import kotlinx.coroutines.delay
import kotlinx.coroutines.launch
import kotlin.math.PI
import kotlin.math.cos
import kotlin.math.roundToInt
import kotlin.math.sin

@Composable
fun SplashScreen(
    onRefreshClick: () -> Unit = {},
    modifier: Modifier = Modifier,
) {
    val view = LocalView.current
    val scope = rememberCoroutineScope()
    val previewPainter = if (LocalInspectionMode.current) {
        painterResource(R.drawable.img_mubarak_logo_splash)
    } else {
        null
    }

    // Flagship staggered entrance choreography
    val logoEntranceScale = remember { Animatable(0.76f) }
    val logoEntranceAlpha = remember { Animatable(0f) }
    val titleAlpha = remember { Animatable(0f) }
    val titleSlideY = remember { Animatable(24f) }
    val refreshAlpha = remember { Animatable(0f) }
    val refreshScale = remember { Animatable(0.84f) }

    LaunchedEffect(Unit) {
        launch {
            logoEntranceAlpha.animateTo(1f, animationSpec = tween(420, easing = FastOutSlowInEasing))
        }
        launch {
            logoEntranceScale.animateTo(
                targetValue = 1f,
                animationSpec = spring(
                    dampingRatio = Spring.DampingRatioMediumBouncy,
                    stiffness = Spring.StiffnessLow,
                ),
            )
        }
        delay(160L)
        launch {
            titleAlpha.animateTo(1f, animationSpec = tween(480, easing = FastOutSlowInEasing))
        }
        launch {
            titleSlideY.animateTo(0f, animationSpec = tween(520, easing = FastOutSlowInEasing))
        }
        delay(180L)
        launch {
            refreshAlpha.animateTo(1f, animationSpec = tween(420, easing = FastOutSlowInEasing))
        }
        launch {
            refreshScale.animateTo(
                targetValue = 1f,
                animationSpec = spring(
                    dampingRatio = Spring.DampingRatioMediumBouncy,
                    stiffness = Spring.StiffnessMediumLow,
                ),
            )
        }
    }

    val infiniteTransition = rememberInfiniteTransition(label = "splash_premium_anim")

    val breathingScale by infiniteTransition.animateFloat(
        initialValue = 0.985f,
        targetValue = 1.022f,
        animationSpec = infiniteRepeatable(
            animation = tween(durationMillis = 1900, easing = FastOutSlowInEasing),
            repeatMode = RepeatMode.Reverse,
        ),
        label = "logo_breathing",
    )

    val outerRingRotation by infiniteTransition.animateFloat(
        initialValue = 0f,
        targetValue = 360f,
        animationSpec = infiniteRepeatable(
            animation = tween(durationMillis = 3600, easing = LinearEasing),
            repeatMode = RepeatMode.Restart,
        ),
        label = "outer_orbit_rotation",
    )

    val reverseAuraRotation by infiniteTransition.animateFloat(
        initialValue = 360f,
        targetValue = 0f,
        animationSpec = infiniteRepeatable(
            animation = tween(durationMillis = 7200, easing = LinearEasing),
            repeatMode = RepeatMode.Restart,
        ),
        label = "reverse_orbit_rotation",
    )

    val iconAmbientRotation by infiniteTransition.animateFloat(
        initialValue = 0f,
        targetValue = 360f,
        animationSpec = infiniteRepeatable(
            animation = tween(durationMillis = 2200, easing = LinearEasing),
            repeatMode = RepeatMode.Restart,
        ),
        label = "refresh_icon_rotation",
    )

    val ambientWave by infiniteTransition.animateFloat(
        initialValue = 0f,
        targetValue = 1f,
        animationSpec = infiniteRepeatable(
            animation = tween(durationMillis = 2600, easing = FastOutSlowInEasing),
            repeatMode = RepeatMode.Restart,
        ),
        label = "ambient_wave",
    )

    val tapSpinBoost = remember { Animatable(0f) }

    // Luxury animated multi-stop shimmer gradient across "Mubarak Telecom"
    val titleShift by infiniteTransition.animateFloat(
        initialValue = 0f,
        targetValue = 1f,
        animationSpec = infiniteRepeatable(
            animation = tween(durationMillis = 2400, easing = LinearEasing),
            repeatMode = RepeatMode.Reverse,
        ),
        label = "title_shimmer",
    )

    val titleBrush = Brush.linearGradient(
        colors = listOf(
            Color(0xFF003B95), // Royal Navy
            Color(0xFF0066CC), // Vivid Sapphire
            Color(0xFF0891B2), // Crisp Cyan
            Color(0xFF059669), // Emerald
            Color(0xFF0047AB), // Deep Blue
        ),
        start = Offset(x = -260f + (titleShift * 420f), y = 0f),
        end = Offset(x = 520f + (titleShift * 420f), y = 110f),
    )

    Box(
        modifier = modifier
            .fillMaxSize()
            .background(Color.White)
            .testTag("splash_screen"),
    ) {
        // Architectural white diamond lattice + soft ambient brand aura behind the logo
        Canvas(modifier = Modifier.fillMaxSize()) {
            val cols = 5
            val tileW = size.width / cols
            val tileH = tileW * 1.45f
            val rows = (size.height / tileH).toInt() + 2

            for (r in -1..rows) {
                for (c in -1..cols) {
                    val cx = c * tileW + if (r % 2 == 0) 0f else tileW * 0.5f
                    val cy = r * tileH * 0.65f
                    val shade = when ((r * 3 + c * 5 + 100) % 4) {
                        0 -> Color(0xFFF4F7FB)
                        1 -> Color(0xFFEDF2FA)
                        2 -> Color(0xFFF9FBFD)
                        else -> Color(0xFFF1F5FA)
                    }
                    val diamond = Path().apply {
                        moveTo(cx, cy - tileH * 0.5f)
                        lineTo(cx + tileW * 0.5f, cy)
                        lineTo(cx, cy + tileH * 0.5f)
                        lineTo(cx - tileW * 0.5f, cy)
                        close()
                    }
                    drawPath(path = diamond, color = shade.copy(alpha = 0.78f))
                }
            }

            // Soft luxury corner glows (very subtle, clean white canvas)
            drawCircle(
                brush = Brush.radialGradient(
                    colors = listOf(
                        Color(0xFF0047AB).copy(alpha = 0.08f),
                        Color.Transparent,
                    ),
                    center = Offset(size.width * 0.14f, size.height * 0.12f),
                    radius = size.minDimension * 0.65f,
                ),
                center = Offset(size.width * 0.14f, size.height * 0.12f),
                radius = size.minDimension * 0.65f,
            )
            drawCircle(
                brush = Brush.radialGradient(
                    colors = listOf(
                        Color(0xFF059669).copy(alpha = 0.065f),
                        Color.Transparent,
                    ),
                    center = Offset(size.width * 0.88f, size.height * 0.86f),
                    radius = size.minDimension * 0.62f,
                ),
                center = Offset(size.width * 0.88f, size.height * 0.86f),
                radius = size.minDimension * 0.62f,
            )

            // Crisp luminous white focus behind logo and title
            drawCircle(
                brush = Brush.radialGradient(
                    colors = listOf(
                        Color.White.copy(alpha = 0.96f),
                        Color.White.copy(alpha = 0.0f),
                    ),
                    center = Offset(size.width * 0.5f, size.height * 0.46f),
                    radius = size.minDimension * 0.66f,
                ),
                center = Offset(size.width * 0.5f, size.height * 0.46f),
                radius = size.minDimension * 0.66f,
            )
        }

        Column(
            modifier = Modifier
                .fillMaxSize()
                .windowInsetsPadding(WindowInsets.safeDrawing)
                .padding(horizontal = 28.dp, vertical = 28.dp),
            horizontalAlignment = Alignment.CenterHorizontally,
            verticalArrangement = Arrangement.Center,
        ) {
            // Premium multi-layer orbital logo medallion
            Box(
                contentAlignment = Alignment.Center,
                modifier = Modifier
                    .size(226.dp)
                    .alpha(logoEntranceAlpha.value)
                    .scale(logoEntranceScale.value),
            ) {
                // Soft expanding ripple aura
                Canvas(modifier = Modifier.fillMaxSize()) {
                    val center = Offset(size.width / 2f, size.height / 2f)
                    val baseRadius = 82.dp.toPx()
                    val waveRadius = baseRadius + (ambientWave * 30.dp.toPx())
                    val waveAlpha = (1f - ambientWave) * 0.22f
                    drawCircle(
                        color = Color(0xFF0066CC).copy(alpha = waveAlpha),
                        radius = waveRadius,
                        center = center,
                        style = Stroke(width = 1.6.dp.toPx()),
                    )

                    // Subtle static outer hairline orbit
                    drawCircle(
                        color = Color(0xFFDBEAFE),
                        radius = 96.dp.toPx(),
                        center = center,
                        style = Stroke(width = 1.dp.toPx()),
                    )
                }

                // Counter-rotating soft dashed inner halo
                Canvas(modifier = Modifier.size(196.dp)) {
                    rotate(degrees = reverseAuraRotation) {
                        drawArc(
                            color = Color(0xFF93C5FD).copy(alpha = 0.55f),
                            startAngle = 0f,
                            sweepAngle = 110f,
                            useCenter = false,
                            style = Stroke(width = 1.6.dp.toPx(), cap = StrokeCap.Round),
                        )
                        drawArc(
                            color = Color(0xFF6EE7B7).copy(alpha = 0.55f),
                            startAngle = 180f,
                            sweepAngle = 110f,
                            useCenter = false,
                            style = Stroke(width = 1.6.dp.toPx(), cap = StrokeCap.Round),
                        )
                    }
                }

                // Primary rotating gradient arc + glowing orbiting dot node
                Canvas(modifier = Modifier.size(182.dp)) {
                    val strokePx = 3.6.dp.toPx()
                    val radius = (size.minDimension - strokePx) / 2f
                    val center = Offset(size.width / 2f, size.height / 2f)

                    rotate(degrees = outerRingRotation) {
                        drawArc(
                            brush = Brush.sweepGradient(
                                colors = listOf(
                                    Color.Transparent,
                                    Color(0xFF059669).copy(alpha = 0.65f),
                                    Color(0xFF06B6D4),
                                    Color(0xFF0047AB),
                                ),
                            ),
                            startAngle = 0f,
                            sweepAngle = 310f,
                            useCenter = false,
                            style = Stroke(width = strokePx, cap = StrokeCap.Round),
                        )
                    }

                    val rad = (outerRingRotation - 50f) * (PI / 180.0)
                    val dotX = center.x + (cos(rad) * radius).toFloat()
                    val dotY = center.y + (sin(rad) * radius).toFloat()
                    drawCircle(
                        color = Color(0xFF0047AB).copy(alpha = 0.25f),
                        radius = 7.dp.toPx(),
                        center = Offset(dotX, dotY),
                    )
                    drawCircle(
                        color = Color(0xFF0047AB),
                        radius = 3.8.dp.toPx(),
                        center = Offset(dotX, dotY),
                    )
                }

                // Porcelain circular logo medallion
                Box(
                    modifier = Modifier
                        .size(156.dp)
                        .scale(breathingScale)
                        .shadow(
                            elevation = 20.dp,
                            shape = CircleShape,
                            ambientColor = Color(0xFF0047AB).copy(alpha = 0.22f),
                            spotColor = Color(0xFF0047AB).copy(alpha = 0.30f),
                        )
                        .clip(CircleShape)
                        .background(Color.White)
                        .border(
                            width = 2.dp,
                            color = Color(0xFFE2E8F0),
                            shape = CircleShape,
                        )
                        .padding(14.dp),
                    contentAlignment = Alignment.Center,
                ) {
                    AsyncImage(
                        model = R.drawable.img_mubarak_logo_splash,
                        contentDescription = stringResource(R.string.cd_brand_logo),
                        placeholder = previewPainter,
                        error = previewPainter,
                        contentScale = ContentScale.Fit,
                        modifier = Modifier
                            .fillMaxSize()
                            .clip(CircleShape),
                    )
                }
            }

            Spacer(modifier = Modifier.height(26.dp))

            // Luxury animated gradient brand title (no extra subtitle or bottom pill)
            Text(
                text = stringResource(R.string.splash_title),
                style = TextStyle(
                    brush = titleBrush,
                    fontSize = 33.sp,
                    fontWeight = FontWeight.ExtraBold,
                    letterSpacing = 0.6.sp,
                    fontFamily = MaterialTheme.typography.headlineMedium.fontFamily,
                ),
                textAlign = TextAlign.Center,
                modifier = Modifier
                    .alpha(titleAlpha.value)
                    .offset { IntOffset(0, titleSlideY.value.roundToInt()) },
            )

            Spacer(modifier = Modifier.height(46.dp))

            // Signature circular rotating refresh medallion (tap to reload & open immediately)
            Box(
                contentAlignment = Alignment.Center,
                modifier = Modifier
                    .size(72.dp)
                    .alpha(refreshAlpha.value)
                    .scale(refreshScale.value),
            ) {
                Canvas(modifier = Modifier.fillMaxSize()) {
                    val strokePx = 2.dp.toPx()
                    rotate(degrees = reverseAuraRotation * 1.4f) {
                        drawArc(
                            brush = Brush.sweepGradient(
                                colors = listOf(
                                    Color.Transparent,
                                    Color(0xFF06B6D4).copy(alpha = 0.55f),
                                    Color(0xFF0047AB).copy(alpha = 0.78f),
                                ),
                            ),
                            startAngle = 0f,
                            sweepAngle = 220f,
                            useCenter = false,
                            style = Stroke(width = strokePx, cap = StrokeCap.Round),
                        )
                    }
                }

                Surface(
                    modifier = Modifier
                        .size(58.dp)
                        .shadow(
                            elevation = 12.dp,
                            shape = CircleShape,
                            ambientColor = Color(0xFF0047AB).copy(alpha = 0.20f),
                            spotColor = Color(0xFF0047AB).copy(alpha = 0.26f),
                        )
                        .clip(CircleShape)
                        .clickable(
                            interactionSource = remember { MutableInteractionSource() },
                            indication = ripple(bounded = true, color = Color(0xFF0047AB)),
                            role = Role.Button,
                            onClick = {
                                view.performHapticFeedback(HapticFeedbackConstants.CLOCK_TICK)
                                scope.launch {
                                    tapSpinBoost.animateTo(
                                        targetValue = tapSpinBoost.value + 360f,
                                        animationSpec = tween(
                                            durationMillis = 520,
                                            easing = FastOutSlowInEasing,
                                        ),
                                    )
                                }
                                onRefreshClick()
                            },
                        )
                        .testTag("splash_refresh_button"),
                    shape = CircleShape,
                    color = Color.White,
                    border = BorderStroke(1.2.dp, Color(0xFFDBEAFE)),
                ) {
                    Box(contentAlignment = Alignment.Center) {
                        Icon(
                            imageVector = Icons.Rounded.Refresh,
                            contentDescription = stringResource(R.string.cd_splash_refresh),
                            tint = Color(0xFF0047AB),
                            modifier = Modifier
                                .size(28.dp)
                                .rotate(iconAmbientRotation + tapSpinBoost.value),
                        )
                    }
                }
            }
        }
    }
}
