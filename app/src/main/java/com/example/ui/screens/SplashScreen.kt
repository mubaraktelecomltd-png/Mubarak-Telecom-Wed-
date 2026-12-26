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

    // Executive staggered entrance choreography
    val logoEntranceScale = remember { Animatable(0.72f) }
    val logoEntranceAlpha = remember { Animatable(0f) }
    val titleAlpha = remember { Animatable(0f) }
    val titleSlideY = remember { Animatable(28f) }
    val titleTracking = remember { Animatable(2.8f) }
    val refreshAlpha = remember { Animatable(0f) }
    val refreshScale = remember { Animatable(0.80f) }
    val tapPulseScale = remember { Animatable(1f) }
    val tapSpinBoost = remember { Animatable(0f) }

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
        delay(140L)
        launch {
            titleAlpha.animateTo(1f, animationSpec = tween(480, easing = FastOutSlowInEasing))
        }
        launch {
            titleSlideY.animateTo(0f, animationSpec = tween(560, easing = FastOutSlowInEasing))
        }
        launch {
            titleTracking.animateTo(0.55f, animationSpec = tween(680, easing = FastOutSlowInEasing))
        }
        delay(170L)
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

    val infiniteTransition = rememberInfiniteTransition(label = "splash_executive_anim")

    val breathingScale by infiniteTransition.animateFloat(
        initialValue = 0.985f,
        targetValue = 1.024f,
        animationSpec = infiniteRepeatable(
            animation = tween(durationMillis = 2000, easing = FastOutSlowInEasing),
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

    val slowOrbitRotation by infiniteTransition.animateFloat(
        initialValue = 360f,
        targetValue = 0f,
        animationSpec = infiniteRepeatable(
            animation = tween(durationMillis = 12000, easing = LinearEasing),
            repeatMode = RepeatMode.Restart,
        ),
        label = "slow_orbit_rotation",
    )

    val midHaloRotation by infiniteTransition.animateFloat(
        initialValue = 360f,
        targetValue = 0f,
        animationSpec = infiniteRepeatable(
            animation = tween(durationMillis = 6200, easing = LinearEasing),
            repeatMode = RepeatMode.Restart,
        ),
        label = "mid_halo_rotation",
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
            animation = tween(durationMillis = 2800, easing = FastOutSlowInEasing),
            repeatMode = RepeatMode.Restart,
        ),
        label = "ambient_wave",
    )

    val titleShift by infiniteTransition.animateFloat(
        initialValue = 0f,
        targetValue = 1f,
        animationSpec = infiniteRepeatable(
            animation = tween(durationMillis = 2600, easing = LinearEasing),
            repeatMode = RepeatMode.Reverse,
        ),
        label = "title_shimmer",
    )

    val sheenShift by infiniteTransition.animateFloat(
        initialValue = -0.6f,
        targetValue = 1.6f,
        animationSpec = infiniteRepeatable(
            animation = tween(durationMillis = 3200, easing = FastOutSlowInEasing),
            repeatMode = RepeatMode.Restart,
        ),
        label = "medallion_sheen",
    )

    val titleBrush = Brush.linearGradient(
        colors = listOf(
            Color(0xFF002E7A), // Deep Royal Navy
            Color(0xFF0057D9), // Vivid Sapphire
            Color(0xFF0891B2), // Crisp Cyan
            Color(0xFF059669), // Emerald
            Color(0xFF0047AB), // Brand Blue
        ),
        start = Offset(x = -280f + (titleShift * 440f), y = 0f),
        end = Offset(x = 540f + (titleShift * 440f), y = 120f),
    )

    Box(
        modifier = modifier
            .fillMaxSize()
            .background(Color(0xFFFCFDFF))
            .testTag("splash_screen"),
    ) {
        // Pearlescent architectural diamond lattice + soft ambient aura + faint watermark orbits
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
                        0 -> Color(0xFFF3F6FB)
                        1 -> Color(0xFFECF2FA)
                        2 -> Color(0xFFF8FAFD)
                        else -> Color(0xFFF0F4FA)
                    }
                    val diamond = Path().apply {
                        moveTo(cx, cy - tileH * 0.5f)
                        lineTo(cx + tileW * 0.5f, cy)
                        lineTo(cx, cy + tileH * 0.5f)
                        lineTo(cx - tileW * 0.5f, cy)
                        close()
                    }
                    drawPath(path = diamond, color = shade.copy(alpha = 0.75f))
                }
            }

            // Whisper-soft ambient corner glows
            drawCircle(
                brush = Brush.radialGradient(
                    colors = listOf(Color(0xFF0047AB).copy(alpha = 0.095f), Color.Transparent),
                    center = Offset(size.width * 0.10f, size.height * 0.10f),
                    radius = size.minDimension * 0.70f,
                ),
                center = Offset(size.width * 0.10f, size.height * 0.10f),
                radius = size.minDimension * 0.70f,
            )
            drawCircle(
                brush = Brush.radialGradient(
                    colors = listOf(Color(0xFF059669).copy(alpha = 0.075f), Color.Transparent),
                    center = Offset(size.width * 0.92f, size.height * 0.88f),
                    radius = size.minDimension * 0.66f,
                ),
                center = Offset(size.width * 0.92f, size.height * 0.88f),
                radius = size.minDimension * 0.66f,
            )

            // Faint concentric architectural backdrop rings
            val focalCenter = Offset(size.width * 0.5f, size.height * 0.45f)
            drawCircle(
                color = Color(0xFF0047AB).copy(alpha = 0.035f),
                radius = size.minDimension * 0.44f,
                center = focalCenter,
                style = Stroke(width = 1.dp.toPx()),
            )
            drawCircle(
                color = Color(0xFF059669).copy(alpha = 0.03f),
                radius = size.minDimension * 0.62f,
                center = focalCenter,
                style = Stroke(width = 1.dp.toPx()),
            )

            // Luminous white center focus behind the emblem and brand name
            drawCircle(
                brush = Brush.radialGradient(
                    colors = listOf(
                        Color.White.copy(alpha = 0.96f),
                        Color.White.copy(alpha = 0.0f),
                    ),
                    center = focalCenter,
                    radius = size.minDimension * 0.64f,
                ),
                center = focalCenter,
                radius = size.minDimension * 0.64f,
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
            // Sculpted triple-layer orbital logo medallion
            Box(
                contentAlignment = Alignment.Center,
                modifier = Modifier
                    .size(238.dp)
                    .alpha(logoEntranceAlpha.value)
                    .scale(logoEntranceScale.value),
            ) {
                // Soft expanding ripple + precision outer compass ticks
                Canvas(modifier = Modifier.fillMaxSize()) {
                    val center = Offset(size.width / 2f, size.height / 2f)
                    val waveRadius = 84.dp.toPx() + (ambientWave * 33.dp.toPx())
                    val waveAlpha = (1f - ambientWave) * 0.24f
                    drawCircle(
                        color = Color(0xFF0066CC).copy(alpha = waveAlpha),
                        radius = waveRadius,
                        center = center,
                        style = Stroke(width = 1.5.dp.toPx()),
                    )

                    val tickRadiusOuter = 109.dp.toPx()
                    val tickRadiusInner = 104.dp.toPx()
                    rotate(degrees = slowOrbitRotation) {
                        for (i in 0 until 24) {
                            val angle = i * (360f / 24f) * (PI / 180.0)
                            val isMajor = i % 6 == 0
                            val rIn = if (isMajor) tickRadiusInner - 2.dp.toPx() else tickRadiusInner
                            val start = Offset(
                                center.x + (cos(angle) * rIn).toFloat(),
                                center.y + (sin(angle) * rIn).toFloat(),
                            )
                            val end = Offset(
                                center.x + (cos(angle) * tickRadiusOuter).toFloat(),
                                center.y + (sin(angle) * tickRadiusOuter).toFloat(),
                            )
                            drawLine(
                                color = if (isMajor) {
                                    Color(0xFF60A5FA).copy(alpha = 0.65f)
                                } else {
                                    Color(0xFFCBD5E1).copy(alpha = 0.55f)
                                },
                                start = start,
                                end = end,
                                strokeWidth = if (isMajor) 2.dp.toPx() else 1.2.dp.toPx(),
                                cap = StrokeCap.Round,
                            )
                        }
                    }
                }

                // Counter-rotating soft dual pastel arcs
                Canvas(modifier = Modifier.size(198.dp)) {
                    rotate(degrees = midHaloRotation) {
                        drawArc(
                            color = Color(0xFF93C5FD).copy(alpha = 0.58f),
                            startAngle = 0f,
                            sweepAngle = 105f,
                            useCenter = false,
                            style = Stroke(width = 1.8.dp.toPx(), cap = StrokeCap.Round),
                        )
                        drawArc(
                            color = Color(0xFF6EE7B7).copy(alpha = 0.62f),
                            startAngle = 180f,
                            sweepAngle = 105f,
                            useCenter = false,
                            style = Stroke(width = 1.8.dp.toPx(), cap = StrokeCap.Round),
                        )
                    }
                }

                // Vibrant rotating gradient orbit arc + dual glowing orbiting nodes
                Canvas(modifier = Modifier.size(182.dp)) {
                    val strokePx = 3.6.dp.toPx()
                    val radius = (size.minDimension - strokePx) / 2f
                    val center = Offset(size.width / 2f, size.height / 2f)

                    rotate(degrees = outerRingRotation) {
                        drawArc(
                            brush = Brush.sweepGradient(
                                colors = listOf(
                                    Color.Transparent,
                                    Color(0xFF059669).copy(alpha = 0.72f),
                                    Color(0xFF06B6D4),
                                    Color(0xFF0047AB),
                                ),
                            ),
                            startAngle = 0f,
                            sweepAngle = 315f,
                            useCenter = false,
                            style = Stroke(width = strokePx, cap = StrokeCap.Round),
                        )
                    }

                    // Primary sapphire orbiting node
                    val radA = (outerRingRotation - 45f) * (PI / 180.0)
                    val dotAX = center.x + (cos(radA) * radius).toFloat()
                    val dotAY = center.y + (sin(radA) * radius).toFloat()
                    drawCircle(
                        color = Color(0xFF0047AB).copy(alpha = 0.24f),
                        radius = 7.5.dp.toPx(),
                        center = Offset(dotAX, dotAY),
                    )
                    drawCircle(
                        color = Color(0xFF0047AB),
                        radius = 3.9.dp.toPx(),
                        center = Offset(dotAX, dotAY),
                    )

                    // Secondary emerald trailing node
                    val radB = (outerRingRotation + 155f) * (PI / 180.0)
                    val dotBX = center.x + (cos(radB) * radius).toFloat()
                    val dotBY = center.y + (sin(radB) * radius).toFloat()
                    drawCircle(
                        color = Color(0xFF10B981).copy(alpha = 0.24f),
                        radius = 5.5.dp.toPx(),
                        center = Offset(dotBX, dotBY),
                    )
                    drawCircle(
                        color = Color(0xFF059669),
                        radius = 2.8.dp.toPx(),
                        center = Offset(dotBX, dotBY),
                    )
                }

                // Double-bezel crystal porcelain logo medallion with soft sheen sweep
                Box(
                    modifier = Modifier
                        .size(156.dp)
                        .scale(breathingScale)
                        .shadow(
                            elevation = 22.dp,
                            shape = CircleShape,
                            ambientColor = Color(0xFF0047AB).copy(alpha = 0.24f),
                            spotColor = Color(0xFF0047AB).copy(alpha = 0.32f),
                        )
                        .clip(CircleShape)
                        .background(Color.White)
                        .border(width = 2.dp, color = Color(0xFFE2E8F0), shape = CircleShape)
                        .padding(5.dp)
                        .clip(CircleShape)
                        .border(width = 1.dp, color = Color(0xFFDBEAFE), shape = CircleShape)
                        .padding(10.dp),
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

                    // Subtle moving glass specular glint across the logo surface
                    Canvas(modifier = Modifier.fillMaxSize()) {
                        val xStart = size.width * (sheenShift - 0.35f)
                        val xEnd = size.width * (sheenShift + 0.35f)
                        drawCircle(
                            brush = Brush.linearGradient(
                                colors = listOf(
                                    Color.Transparent,
                                    Color.White.copy(alpha = 0.36f),
                                    Color.Transparent,
                                ),
                                start = Offset(xStart, 0f),
                                end = Offset(xEnd, size.height),
                            ),
                        )
                    }
                }
            }

            Spacer(modifier = Modifier.height(26.dp))

            // Executive animated gradient brand title (zero extra text or bottom badge)
            Text(
                text = stringResource(R.string.splash_title),
                style = TextStyle(
                    brush = titleBrush,
                    fontSize = 34.sp,
                    fontWeight = FontWeight.ExtraBold,
                    letterSpacing = titleTracking.value.sp,
                    fontFamily = MaterialTheme.typography.headlineMedium.fontFamily,
                ),
                textAlign = TextAlign.Center,
                modifier = Modifier
                    .alpha(titleAlpha.value)
                    .offset { IntOffset(0, titleSlideY.value.roundToInt()) },
            )

            Spacer(modifier = Modifier.height(48.dp))

            // Sculpted circular rotating refresh medallion (tap to reload & open immediately)
            Box(
                contentAlignment = Alignment.Center,
                modifier = Modifier
                    .size(78.dp)
                    .alpha(refreshAlpha.value)
                    .scale(refreshScale.value * tapPulseScale.value),
            ) {
                Canvas(modifier = Modifier.fillMaxSize()) {
                    val strokePx = 2.2.dp.toPx()
                    rotate(degrees = midHaloRotation * 1.45f) {
                        drawArc(
                            brush = Brush.sweepGradient(
                                colors = listOf(
                                    Color.Transparent,
                                    Color(0xFF10B981).copy(alpha = 0.55f),
                                    Color(0xFF06B6D4).copy(alpha = 0.72f),
                                    Color(0xFF0047AB).copy(alpha = 0.88f),
                                ),
                            ),
                            startAngle = 0f,
                            sweepAngle = 240f,
                            useCenter = false,
                            style = Stroke(width = strokePx, cap = StrokeCap.Round),
                        )
                    }
                }

                Surface(
                    modifier = Modifier
                        .size(60.dp)
                        .shadow(
                            elevation = 14.dp,
                            shape = CircleShape,
                            ambientColor = Color(0xFF0047AB).copy(alpha = 0.22f),
                            spotColor = Color(0xFF0047AB).copy(alpha = 0.28f),
                        )
                        .clip(CircleShape)
                        .clickable(
                            interactionSource = remember { MutableInteractionSource() },
                            indication = ripple(bounded = true, color = Color(0xFF0047AB)),
                            role = Role.Button,
                            onClick = {
                                view.performHapticFeedback(HapticFeedbackConstants.CLOCK_TICK)
                                scope.launch {
                                    launch {
                                        tapPulseScale.animateTo(0.89f, tween(90))
                                        tapPulseScale.animateTo(
                                            1f,
                                            spring(
                                                dampingRatio = Spring.DampingRatioMediumBouncy,
                                                stiffness = Spring.StiffnessMedium,
                                            ),
                                        )
                                    }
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
                                .size(29.dp)
                                .rotate(iconAmbientRotation + tapSpinBoost.value),
                        )
                    }
                }
            }
        }
    }
}
