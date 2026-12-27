package com.example.ui.screens

import android.view.HapticFeedbackConstants
import androidx.compose.animation.core.Animatable
import androidx.compose.animation.core.CubicBezierEasing
import androidx.compose.animation.core.FastOutSlowInEasing
import androidx.compose.animation.core.LinearEasing
import androidx.compose.animation.core.RepeatMode
import androidx.compose.animation.core.Spring
import androidx.compose.animation.core.animateFloat
import androidx.compose.animation.core.infiniteRepeatable
import androidx.compose.animation.core.rememberInfiniteTransition
import androidx.compose.animation.core.spring
import androidx.compose.animation.core.tween
import androidx.compose.foundation.Canvas
import androidx.compose.foundation.Image
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.interaction.MutableInteractionSource
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.BoxWithConstraints
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.WindowInsets
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.offset
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.safeDrawing
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.layout.windowInsetsPadding
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.rounded.Refresh
import androidx.compose.material3.Icon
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
import androidx.compose.ui.geometry.CornerRadius
import androidx.compose.ui.geometry.Offset
import androidx.compose.ui.geometry.Size
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.PathEffect
import androidx.compose.ui.graphics.StrokeCap
import androidx.compose.ui.graphics.drawscope.Stroke
import androidx.compose.ui.graphics.drawscope.rotate
import androidx.compose.ui.layout.ContentScale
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
import com.example.R
import com.example.ui.theme.BrandFontFamily
import kotlinx.coroutines.delay
import kotlinx.coroutines.launch
import kotlin.math.PI
import kotlin.math.abs
import kotlin.math.cos
import kotlin.math.roundToInt
import kotlin.math.sin

// Cohesive Midnight Sapphire Palette (aligned with colors.xml brand_surface #FF030D22 for zero flash)
private val AbyssNavy = Color(0xFF020918)
private val MidnightBase = Color(0xFF030D22)
private val SapphireMid = Color(0xFF06193D)
private val RoyalDepth = Color(0xFF0B275A)
private val ElectricAzure = Color(0xFF2575FC)
private val IceCyan = Color(0xFF56CCF2)
private val PlatinumIce = Color(0xFFE6F3FF)
private val MedallionTop = Color(0xFF10326E)
private val MedallionBottom = Color(0xFF06183A)

private val SilkEase = CubicBezierEasing(0.22f, 1f, 0.36f, 1f)

@Composable
fun SplashScreen(
    onRefreshClick: () -> Unit = {},
    modifier: Modifier = Modifier,
) {
    val view = LocalView.current
    val scope = rememberCoroutineScope()

    // Choreographed entrance animations
    val backdropFade = remember { Animatable(0f) }
    val emblemAlpha = remember { Animatable(0f) }
    val emblemScale = remember { Animatable(0.88f) }
    val wordmarkAlpha = remember { Animatable(0f) }
    val wordmarkOffset = remember { Animatable(14f) }
    val wordmarkTracking = remember { Animatable(1.6f) }
    val accentScale = remember { Animatable(0f) }
    val loaderAlpha = remember { Animatable(0f) }
    val loaderScale = remember { Animatable(0.84f) }
    val tapBounce = remember { Animatable(1f) }
    val tapSpin = remember { Animatable(0f) }

    LaunchedEffect(Unit) {
        launch { backdropFade.animateTo(1f, tween(520, easing = SilkEase)) }
        launch { emblemAlpha.animateTo(1f, tween(420, easing = SilkEase)) }
        launch {
            emblemScale.animateTo(
                targetValue = 1f,
                animationSpec = spring(dampingRatio = 0.78f, stiffness = Spring.StiffnessMediumLow),
            )
        }
        launch { loaderAlpha.animateTo(1f, tween(420, easing = SilkEase)) }
        launch {
            loaderScale.animateTo(
                targetValue = 1f,
                animationSpec = spring(dampingRatio = 0.76f, stiffness = Spring.StiffnessMedium),
            )
        }
        delay(80L)
        launch { wordmarkAlpha.animateTo(1f, tween(420, easing = SilkEase)) }
        launch { wordmarkOffset.animateTo(0f, tween(460, easing = SilkEase)) }
        launch { wordmarkTracking.animateTo(-0.35f, tween(560, easing = SilkEase)) }
        delay(90L)
        accentScale.animateTo(1f, tween(420, easing = SilkEase))
    }

    val motion = rememberInfiniteTransition(label = "mubarak_splash_motion")

    val auraBreath by motion.animateFloat(
        initialValue = 0.92f,
        targetValue = 1.08f,
        animationSpec = infiniteRepeatable(
            animation = tween(durationMillis = 3600, easing = FastOutSlowInEasing),
            repeatMode = RepeatMode.Reverse,
        ),
        label = "aura_breath",
    )

    val emblemFloat by motion.animateFloat(
        initialValue = -2.2f,
        targetValue = 2.2f,
        animationSpec = infiniteRepeatable(
            animation = tween(durationMillis = 3800, easing = FastOutSlowInEasing),
            repeatMode = RepeatMode.Reverse,
        ),
        label = "emblem_float",
    )

    val rimSweepAngle by motion.animateFloat(
        initialValue = 0f,
        targetValue = 360f,
        animationSpec = infiniteRepeatable(
            animation = tween(durationMillis = 7200, easing = LinearEasing),
            repeatMode = RepeatMode.Restart,
        ),
        label = "rim_sweep",
    )

    val sheenProgress by motion.animateFloat(
        initialValue = -1.2f,
        targetValue = 2.2f,
        animationSpec = infiniteRepeatable(
            animation = tween(durationMillis = 4400, easing = FastOutSlowInEasing),
            repeatMode = RepeatMode.Restart,
        ),
        label = "glass_sheen",
    )

    val titleShimmer by motion.animateFloat(
        initialValue = 0f,
        targetValue = 1f,
        animationSpec = infiniteRepeatable(
            animation = tween(durationMillis = 3400, easing = FastOutSlowInEasing),
            repeatMode = RepeatMode.Reverse,
        ),
        label = "title_shimmer",
    )

    val orbitAngle by motion.animateFloat(
        initialValue = 0f,
        targetValue = 360f,
        animationSpec = infiniteRepeatable(
            animation = tween(durationMillis = 1550, easing = LinearEasing),
            repeatMode = RepeatMode.Restart,
        ),
        label = "chronometer_orbit",
    )

    val arcSweep by motion.animateFloat(
        initialValue = 72f,
        targetValue = 248f,
        animationSpec = infiniteRepeatable(
            animation = tween(durationMillis = 1350, easing = FastOutSlowInEasing),
            repeatMode = RepeatMode.Reverse,
        ),
        label = "chronometer_sweep",
    )

    val innerDashAngle by motion.animateFloat(
        initialValue = 360f,
        targetValue = 0f,
        animationSpec = infiniteRepeatable(
            animation = tween(durationMillis = 6800, easing = LinearEasing),
            repeatMode = RepeatMode.Restart,
        ),
        label = "inner_dash_orbit",
    )

    val pulseProgress by motion.animateFloat(
        initialValue = 0f,
        targetValue = 1f,
        animationSpec = infiniteRepeatable(
            animation = tween(durationMillis = 2600, easing = FastOutSlowInEasing),
            repeatMode = RepeatMode.Restart,
        ),
        label = "pulse_ring",
    )

    val iconSpin by motion.animateFloat(
        initialValue = 0f,
        targetValue = 360f,
        animationSpec = infiniteRepeatable(
            animation = tween(durationMillis = 2800, easing = LinearEasing),
            repeatMode = RepeatMode.Restart,
        ),
        label = "refresh_spin",
    )

    val wordmarkBrush = Brush.linearGradient(
        colors = listOf(
            Color.White.copy(alpha = 0.92f),
            PlatinumIce,
            IceCyan.copy(alpha = 0.92f),
            Color.White,
        ),
        start = Offset(x = -220f + (titleShimmer * 420f), y = 0f),
        end = Offset(x = 380f + (titleShimmer * 420f), y = 60f),
    )

    val dashEffect = remember { PathEffect.dashPathEffect(floatArrayOf(4.5f, 9f), 0f) }

    BoxWithConstraints(
        modifier = modifier
            .fillMaxSize()
            .background(
                brush = Brush.verticalGradient(
                    colorStops = arrayOf(
                        0.00f to AbyssNavy,
                        0.38f to MidnightBase,
                        0.72f to SapphireMid,
                        1.00f to RoyalDepth,
                    ),
                ),
            )
            .testTag("splash_screen"),
    ) {
        val compactHeight = maxHeight < 640.dp

        // Refined architectural sapphire backdrop (clean, cohesive, zero visual clutter)
        SplashBackdrop(
            alpha = backdropFade.value,
            auraBreath = auraBreath,
            modifier = Modifier.fillMaxSize(),
        )

        Column(
            modifier = Modifier
                .fillMaxSize()
                .windowInsetsPadding(WindowInsets.safeDrawing)
                .padding(horizontal = 32.dp),
            horizontalAlignment = Alignment.CenterHorizontally,
            verticalArrangement = Arrangement.Center,
        ) {
            Spacer(modifier = Modifier.weight(0.9f))

            // Seamless single-jewel emblem inside a refined frosted sapphire plinth
            BrandEmblemJewel(
                emblemAlpha = emblemAlpha.value,
                emblemScale = emblemScale.value,
                emblemFloatDp = emblemFloat,
                auraBreath = auraBreath,
                rimSweepAngle = rimSweepAngle,
                sheenProgress = sheenProgress,
            )

            Spacer(modifier = Modifier.height(if (compactHeight) 22.dp else 28.dp))

            // Clean executive wordmark (zero extra subtitle/tagline text)
            Text(
                text = stringResource(R.string.splash_title),
                style = TextStyle(
                    brush = wordmarkBrush,
                    fontFamily = BrandFontFamily,
                    fontWeight = FontWeight.Bold,
                    fontSize = if (compactHeight) 26.sp else 29.sp,
                    letterSpacing = wordmarkTracking.value.sp,
                ),
                textAlign = TextAlign.Center,
                modifier = Modifier
                    .alpha(wordmarkAlpha.value)
                    .offset { IntOffset(0, wordmarkOffset.value.roundToInt()) },
            )

            Spacer(modifier = Modifier.height(12.dp))

            // Minimal hairline horizon accent
            Box(
                modifier = Modifier
                    .scale(scaleX = accentScale.value, scaleY = 1f)
                    .width(52.dp)
                    .height(1.4.dp)
                    .clip(CircleShape)
                    .background(
                        brush = Brush.horizontalGradient(
                            colors = listOf(
                                Color.Transparent,
                                IceCyan.copy(alpha = 0.65f),
                                Color.White.copy(alpha = 0.90f),
                                IceCyan.copy(alpha = 0.65f),
                                Color.Transparent,
                            ),
                        ),
                    ),
            )

            Spacer(modifier = Modifier.height(if (compactHeight) 36.dp else 54.dp))

            // Precision 24-tick sapphire-cyan orbital refresh chronometer (always visible)
            ChronometerRefreshLoader(
                loaderAlpha = loaderAlpha.value,
                loaderScale = loaderScale.value * tapBounce.value,
                orbitAngle = orbitAngle,
                arcSweep = arcSweep,
                innerDashAngle = innerDashAngle,
                pulseProgress = pulseProgress,
                iconAngle = iconSpin + tapSpin.value,
                dashEffect = dashEffect,
                onClick = {
                    view.performHapticFeedback(HapticFeedbackConstants.CLOCK_TICK)
                    scope.launch {
                        launch {
                            tapBounce.animateTo(0.88f, tween(75))
                            tapBounce.animateTo(
                                targetValue = 1f,
                                animationSpec = spring(
                                    dampingRatio = Spring.DampingRatioMediumBouncy,
                                    stiffness = Spring.StiffnessMedium,
                                ),
                            )
                        }
                        tapSpin.animateTo(
                            targetValue = tapSpin.value + 360f,
                            animationSpec = tween(500, easing = SilkEase),
                        )
                    }
                    onRefreshClick()
                },
            )

            Spacer(modifier = Modifier.weight(1.1f))
        }
    }
}

@Composable
private fun SplashBackdrop(
    alpha: Float,
    auraBreath: Float,
    modifier: Modifier = Modifier,
) {
    Canvas(modifier = modifier.alpha(alpha)) {
        val focal = Offset(size.width * 0.5f, size.height * 0.40f)
        val minDim = size.minDimension

        // Soft primary sapphire spotlight framing the brand emblem
        val primaryRadius = minDim * 0.72f * auraBreath
        drawCircle(
            brush = Brush.radialGradient(
                colorStops = arrayOf(
                    0.00f to ElectricAzure.copy(alpha = 0.24f),
                    0.42f to IceCyan.copy(alpha = 0.07f),
                    1.00f to Color.Transparent,
                ),
                center = focal,
                radius = primaryRadius,
            ),
            center = focal,
            radius = primaryRadius,
        )

        // Subtle zenith atmospheric glow at top edge
        val zenithCenter = Offset(size.width * 0.5f, -size.height * 0.06f)
        drawCircle(
            brush = Brush.radialGradient(
                colors = listOf(ElectricAzure.copy(alpha = 0.14f), Color.Transparent),
                center = zenithCenter,
                radius = minDim * 0.90f,
            ),
            center = zenithCenter,
            radius = minDim * 0.90f,
        )

        // Quiet architectural concentric meridian rings
        listOf(
            0.34f to 0.060f,
            0.54f to 0.036f,
            0.76f to 0.020f,
        ).forEach { (factor, ringAlpha) ->
            drawCircle(
                color = PlatinumIce.copy(alpha = ringAlpha),
                radius = minDim * factor,
                center = focal,
                style = Stroke(width = 0.75.dp.toPx()),
            )
        }

        // Whisper-quiet cardinal hairline crosshairs around inner meridian
        val innerR = minDim * 0.34f
        val tickLen = 10.dp.toPx()
        val crosshairColor = PlatinumIce.copy(alpha = 0.09f)
        val strokePx = 0.8.dp.toPx()
        drawLine(
            color = crosshairColor,
            start = Offset(focal.x, focal.y - innerR - tickLen),
            end = Offset(focal.x, focal.y - innerR + tickLen),
            strokeWidth = strokePx,
            cap = StrokeCap.Round,
        )
        drawLine(
            color = crosshairColor,
            start = Offset(focal.x, focal.y + innerR - tickLen),
            end = Offset(focal.x, focal.y + innerR + tickLen),
            strokeWidth = strokePx,
            cap = StrokeCap.Round,
        )
        drawLine(
            color = crosshairColor,
            start = Offset(focal.x - innerR - tickLen, focal.y),
            end = Offset(focal.x - innerR + tickLen, focal.y),
            strokeWidth = strokePx,
            cap = StrokeCap.Round,
        )
        drawLine(
            color = crosshairColor,
            start = Offset(focal.x + innerR - tickLen, focal.y),
            end = Offset(focal.x + innerR + tickLen, focal.y),
            strokeWidth = strokePx,
            cap = StrokeCap.Round,
        )

        // Subtle peripheral vignette focusing attention inward
        drawRect(
            brush = Brush.radialGradient(
                colorStops = arrayOf(
                    0.00f to Color.Transparent,
                    0.62f to Color.Transparent,
                    1.00f to Color.Black.copy(alpha = 0.30f),
                ),
                center = Offset(size.width * 0.5f, size.height * 0.48f),
                radius = size.maxDimension * 0.78f,
            ),
        )
    }
}

@Composable
private fun BrandEmblemJewel(
    emblemAlpha: Float,
    emblemScale: Float,
    emblemFloatDp: Float,
    auraBreath: Float,
    rimSweepAngle: Float,
    sheenProgress: Float,
) {
    val plinthShape = RoundedCornerShape(40.dp)
    val logoShape = RoundedCornerShape(28.dp)

    Box(
        contentAlignment = Alignment.Center,
        modifier = Modifier
            .size(182.dp)
            .alpha(emblemAlpha)
            .scale(emblemScale)
            .offset { IntOffset(0, emblemFloatDp.dp.roundToPx()) },
    ) {
        // Grounded sapphire ambient aura below the jewel
        Box(
            modifier = Modifier
                .size(144.dp)
                .offset(y = 14.dp)
                .scale(auraBreath)
                .background(
                    brush = Brush.radialGradient(
                        colors = listOf(
                            ElectricAzure.copy(alpha = 0.34f),
                            IceCyan.copy(alpha = 0.10f),
                            Color.Transparent,
                        ),
                    ),
                    shape = RoundedCornerShape(42.dp),
                ),
        )

        // Recessed frosted-glass sapphire plinth (eliminates double white box framing)
        Box(
            modifier = Modifier
                .size(164.dp)
                .clip(plinthShape)
                .background(
                    brush = Brush.verticalGradient(
                        colors = listOf(
                            Color.White.copy(alpha = 0.085f),
                            Color.White.copy(alpha = 0.025f),
                        ),
                    ),
                )
                .border(
                    width = 0.9.dp,
                    brush = Brush.verticalGradient(
                        colors = listOf(
                            Color.White.copy(alpha = 0.24f),
                            IceCyan.copy(alpha = 0.12f),
                            Color.White.copy(alpha = 0.04f),
                        ),
                    ),
                    shape = plinthShape,
                ),
        )

        // Single ultra-thin sweeping specular hairline rim (concentric radius 28 + 6 = 34.dp)
        Canvas(modifier = Modifier.size(152.dp)) {
            val stroke = 1.15.dp.toPx()
            val corner = CornerRadius(34.dp.toPx(), 34.dp.toPx())
            rotate(degrees = rimSweepAngle) {
                drawRoundRect(
                    brush = Brush.sweepGradient(
                        colorStops = arrayOf(
                            0.00f to Color.White.copy(alpha = 0.03f),
                            0.58f to ElectricAzure.copy(alpha = 0.16f),
                            0.82f to IceCyan.copy(alpha = 0.62f),
                            0.94f to Color.White.copy(alpha = 0.86f),
                            1.00f to Color.White.copy(alpha = 0.03f),
                        ),
                    ),
                    topLeft = Offset(stroke / 2f, stroke / 2f),
                    size = Size(size.width - stroke, size.height - stroke),
                    cornerRadius = corner,
                    style = Stroke(width = stroke),
                )
            }
        }

        // Full-bleed crisp brand mark clipped snugly so its built-in blue border forms the jewel edge
        Box(
            contentAlignment = Alignment.Center,
            modifier = Modifier
                .size(140.dp)
                .shadow(
                    elevation = 24.dp,
                    shape = logoShape,
                    ambientColor = ElectricAzure.copy(alpha = 0.42f),
                    spotColor = Color.Black.copy(alpha = 0.60f),
                )
                .clip(logoShape)
                .background(Color.White),
        ) {
            Image(
                painter = painterResource(R.drawable.img_mubarak_logo_splash),
                contentDescription = stringResource(R.string.cd_brand_logo),
                contentScale = ContentScale.Crop,
                modifier = Modifier
                    .fillMaxSize()
                    .scale(1.015f),
            )

            // Restrained diagonal glass sheen sweeping periodically over the logo surface
            Canvas(modifier = Modifier.fillMaxSize()) {
                val startX = size.width * (sheenProgress - 0.34f)
                val endX = size.width * (sheenProgress + 0.34f)
                drawRect(
                    brush = Brush.linearGradient(
                        colors = listOf(
                            Color.Transparent,
                            Color.White.copy(alpha = 0.24f),
                            Color.Transparent,
                        ),
                        start = Offset(startX, 0f),
                        end = Offset(endX, size.height),
                    ),
                )
            }
        }
    }
}

@Composable
private fun ChronometerRefreshLoader(
    loaderAlpha: Float,
    loaderScale: Float,
    orbitAngle: Float,
    arcSweep: Float,
    innerDashAngle: Float,
    pulseProgress: Float,
    iconAngle: Float,
    dashEffect: PathEffect,
    onClick: () -> Unit,
) {
    Box(
        contentAlignment = Alignment.Center,
        modifier = Modifier
            .size(116.dp)
            .alpha(loaderAlpha)
            .scale(loaderScale),
    ) {
        Canvas(modifier = Modifier.fillMaxSize()) {
            val center = Offset(size.width / 2f, size.height / 2f)

            // Gentle expanding sonar ring radiating outward
            val pulseRadius = 32.dp.toPx() + (pulseProgress * 22.dp.toPx())
            val pulseAlpha = (1f - pulseProgress) * 0.22f
            drawCircle(
                color = IceCyan.copy(alpha = pulseAlpha),
                radius = pulseRadius,
                center = center,
                style = Stroke(width = 1.dp.toPx()),
            )

            // Precision 24-tick watchmaker bezel illuminating behind the comet tip
            val tickInner = 47.dp.toPx()
            val tickOuter = 51.dp.toPx()
            val headAngle = (orbitAngle + arcSweep) % 360f
            for (i in 0 until 24) {
                val deg = i * 15f
                val rawDiff = abs(((deg - headAngle + 540f) % 360f) - 180f)
                val highlight = (1f - (rawDiff / 60f)).coerceIn(0f, 1f)
                val isCardinal = (i % 6 == 0)
                val rad = deg * (PI / 180.0)
                val rIn = if (isCardinal) tickInner - 2.dp.toPx() else tickInner
                val start = Offset(
                    center.x + (cos(rad) * rIn).toFloat(),
                    center.y + (sin(rad) * rIn).toFloat(),
                )
                val end = Offset(
                    center.x + (cos(rad) * tickOuter).toFloat(),
                    center.y + (sin(rad) * tickOuter).toFloat(),
                )
                val tickColor = if (highlight > 0.08f) {
                    IceCyan.copy(alpha = 0.24f + (highlight * 0.72f))
                } else {
                    PlatinumIce.copy(alpha = if (isCardinal) 0.26f else 0.11f)
                }
                drawLine(
                    color = tickColor,
                    start = start,
                    end = end,
                    strokeWidth = if (isCardinal) 1.5.dp.toPx() else 0.9.dp.toPx(),
                    cap = StrokeCap.Round,
                )
            }

            // Counter-rotating faint inner dashed ring
            rotate(degrees = innerDashAngle, pivot = center) {
                drawCircle(
                    color = PlatinumIce.copy(alpha = 0.16f),
                    radius = 32.dp.toPx(),
                    center = center,
                    style = Stroke(width = 0.9.dp.toPx(), pathEffect = dashEffect),
                )
            }

            // Recessed hairline track ring
            val mainRadius = 39.5.dp.toPx()
            val mainStroke = 2.8.dp.toPx()
            val arcTopLeft = Offset(center.x - mainRadius, center.y - mainRadius)
            val arcSize = Size(mainRadius * 2f, mainRadius * 2f)
            drawCircle(
                color = Color.White.copy(alpha = 0.10f),
                radius = mainRadius,
                center = center,
                style = Stroke(width = mainStroke),
            )

            // Cohesive sapphire-cyan-platinum comet sweep dynamically aligned to the moving tip
            val tipFraction = (arcSweep / 360f).coerceIn(0.18f, 0.85f)
            val sapphireSweep = Brush.sweepGradient(
                colorStops = arrayOf(
                    0.00f to ElectricAzure.copy(alpha = 0.0f),
                    (tipFraction * 0.42f) to ElectricAzure.copy(alpha = 0.68f),
                    (tipFraction * 0.80f) to IceCyan,
                    tipFraction to Color.White,
                    1.00f to Color.White,
                ),
                center = center,
            )

            // Soft cobalt-cyan ambient glow behind active arc
            rotate(degrees = orbitAngle - 8f, pivot = center) {
                drawArc(
                    brush = sapphireSweep,
                    startAngle = 0f,
                    sweepAngle = arcSweep * 0.94f,
                    useCenter = false,
                    topLeft = arcTopLeft,
                    size = arcSize,
                    alpha = 0.30f,
                    style = Stroke(width = mainStroke + 5.dp.toPx(), cap = StrokeCap.Round),
                )
            }

            // Razor-crisp active orbiting arc
            rotate(degrees = orbitAngle, pivot = center) {
                drawArc(
                    brush = sapphireSweep,
                    startAngle = 0f,
                    sweepAngle = arcSweep,
                    useCenter = false,
                    topLeft = arcTopLeft,
                    size = arcSize,
                    style = Stroke(width = mainStroke, cap = StrokeCap.Round),
                )
            }

            // Luminous pinpoint comet bead at leading arc tip
            val tipRad = (orbitAngle + arcSweep) * (PI / 180.0)
            val tip = Offset(
                center.x + (cos(tipRad) * mainRadius).toFloat(),
                center.y + (sin(tipRad) * mainRadius).toFloat(),
            )
            drawCircle(
                brush = Brush.radialGradient(
                    colors = listOf(Color.White, IceCyan.copy(alpha = 0.68f), Color.Transparent),
                    center = tip,
                    radius = 8.dp.toPx(),
                ),
                radius = 8.dp.toPx(),
                center = tip,
            )
            drawCircle(
                color = Color.White,
                radius = 2.2.dp.toPx(),
                center = tip,
            )
        }

        // Sleek frosted dark-sapphire glass medallion button (56.dp >= 48.dp touch target)
        Surface(
            modifier = Modifier
                .size(56.dp)
                .shadow(
                    elevation = 16.dp,
                    shape = CircleShape,
                    ambientColor = ElectricAzure.copy(alpha = 0.45f),
                    spotColor = Color.Black.copy(alpha = 0.55f),
                )
                .clip(CircleShape)
                .clickable(
                    interactionSource = remember { MutableInteractionSource() },
                    indication = ripple(bounded = true, color = IceCyan),
                    role = Role.Button,
                    onClick = onClick,
                )
                .testTag("splash_refresh_button"),
            shape = CircleShape,
            color = Color.Transparent,
        ) {
            Box(
                contentAlignment = Alignment.Center,
                modifier = Modifier
                    .fillMaxSize()
                    .background(
                        brush = Brush.verticalGradient(
                            colors = listOf(MedallionTop, MedallionBottom),
                        ),
                    )
                    .border(
                        width = 1.dp,
                        brush = Brush.verticalGradient(
                            colors = listOf(
                                Color.White.copy(alpha = 0.34f),
                                IceCyan.copy(alpha = 0.22f),
                                Color.White.copy(alpha = 0.05f),
                            ),
                        ),
                        shape = CircleShape,
                    ),
            ) {
                Icon(
                    imageVector = Icons.Rounded.Refresh,
                    contentDescription = stringResource(R.string.cd_splash_refresh),
                    tint = PlatinumIce,
                    modifier = Modifier
                        .size(25.dp)
                        .rotate(iconAngle),
                )
            }
        }
    }
}
