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
import androidx.compose.foundation.BorderStroke
import androidx.compose.foundation.Canvas
import androidx.compose.foundation.Image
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
import kotlin.math.hypot
import kotlin.math.roundToInt
import kotlin.math.sin

// Executive Midnight Sapphire Palette (matches colors.xml brand_surface #FF030D22 for zero flash)
private val MidnightDeep = Color(0xFF030D22)
private val MidnightRoyal = Color(0xFF061B44)
private val MidnightSapphire = Color(0xFF0A2C6B)
private val ElectricAzure = Color(0xFF2589FF)
private val LuminousCyan = Color(0xFF38BDF8)
private val VividEmerald = Color(0xFF34D399)
private val WarmGold = Color(0xFFFBBF24)
private val SoftCoral = Color(0xFFFB7185)
private val BrandRoyalBlue = Color(0xFF0047AB)
private val IceWhite = Color(0xFFE0F2FE)
private val PlatinumTint = Color(0xFFF8FAFC)

private val SilkEase = CubicBezierEasing(0.22f, 1f, 0.36f, 1f)

@Composable
fun SplashScreen(
    onRefreshClick: () -> Unit = {},
    modifier: Modifier = Modifier,
) {
    val view = LocalView.current
    val scope = rememberCoroutineScope()

    // Choreographed flagship entrance sequence
    val backdropFade = remember { Animatable(0f) }
    val emblemAlpha = remember { Animatable(0f) }
    val emblemScale = remember { Animatable(0.82f) }
    val wordmarkAlpha = remember { Animatable(0f) }
    val wordmarkSlide = remember { Animatable(18f) }
    val wordmarkTracking = remember { Animatable(2.0f) }
    val dividerScale = remember { Animatable(0f) }
    val loaderAlpha = remember { Animatable(0f) }
    val loaderScale = remember { Animatable(0.76f) }
    val tapBounce = remember { Animatable(1f) }
    val tapSpin = remember { Animatable(0f) }

    LaunchedEffect(Unit) {
        launch {
            backdropFade.animateTo(1f, animationSpec = tween(520, easing = SilkEase))
        }
        launch {
            emblemAlpha.animateTo(1f, animationSpec = tween(380, easing = SilkEase))
        }
        launch {
            emblemScale.animateTo(
                targetValue = 1f,
                animationSpec = spring(dampingRatio = 0.72f, stiffness = Spring.StiffnessMediumLow),
            )
        }
        launch {
            loaderAlpha.animateTo(1f, animationSpec = tween(360, easing = SilkEase))
        }
        launch {
            loaderScale.animateTo(
                targetValue = 1f,
                animationSpec = spring(dampingRatio = 0.70f, stiffness = Spring.StiffnessMedium),
            )
        }
        delay(95L)
        launch {
            wordmarkAlpha.animateTo(1f, animationSpec = tween(420, easing = SilkEase))
        }
        launch {
            wordmarkSlide.animateTo(0f, animationSpec = tween(460, easing = SilkEase))
        }
        launch {
            wordmarkTracking.animateTo(-0.3f, animationSpec = tween(600, easing = SilkEase))
        }
        delay(100L)
        dividerScale.animateTo(1f, animationSpec = tween(440, easing = SilkEase))
    }

    val motion = rememberInfiniteTransition(label = "executive_splash_motion")

    val emblemFloat by motion.animateFloat(
        initialValue = -3f,
        targetValue = 3f,
        animationSpec = infiniteRepeatable(
            animation = tween(durationMillis = 3400, easing = FastOutSlowInEasing),
            repeatMode = RepeatMode.Reverse,
        ),
        label = "emblem_float",
    )

    val auraBreath by motion.animateFloat(
        initialValue = 0.88f,
        targetValue = 1.12f,
        animationSpec = infiniteRepeatable(
            animation = tween(durationMillis = 3000, easing = FastOutSlowInEasing),
            repeatMode = RepeatMode.Reverse,
        ),
        label = "aura_breath",
    )

    val rimRotation by motion.animateFloat(
        initialValue = 0f,
        targetValue = 360f,
        animationSpec = infiniteRepeatable(
            animation = tween(durationMillis = 4600, easing = LinearEasing),
            repeatMode = RepeatMode.Restart,
        ),
        label = "card_rim_rotation",
    )

    val outerRimRotation by motion.animateFloat(
        initialValue = 360f,
        targetValue = 0f,
        animationSpec = infiniteRepeatable(
            animation = tween(durationMillis = 9200, easing = LinearEasing),
            repeatMode = RepeatMode.Restart,
        ),
        label = "outer_rim_rotation",
    )

    val sheenShift by motion.animateFloat(
        initialValue = -1.0f,
        targetValue = 2.0f,
        animationSpec = infiniteRepeatable(
            animation = tween(durationMillis = 3600, easing = FastOutSlowInEasing),
            repeatMode = RepeatMode.Restart,
        ),
        label = "glass_sheen",
    )

    val satelliteAngle by motion.animateFloat(
        initialValue = 0f,
        targetValue = 360f,
        animationSpec = infiniteRepeatable(
            animation = tween(durationMillis = 7600, easing = LinearEasing),
            repeatMode = RepeatMode.Restart,
        ),
        label = "satellite_orbit",
    )

    val titleShift by motion.animateFloat(
        initialValue = 0f,
        targetValue = 1f,
        animationSpec = infiniteRepeatable(
            animation = tween(durationMillis = 3000, easing = LinearEasing),
            repeatMode = RepeatMode.Reverse,
        ),
        label = "title_shimmer",
    )

    val orbitAngle by motion.animateFloat(
        initialValue = 0f,
        targetValue = 360f,
        animationSpec = infiniteRepeatable(
            animation = tween(durationMillis = 1450, easing = LinearEasing),
            repeatMode = RepeatMode.Restart,
        ),
        label = "primary_orbit",
    )

    val innerDashAngle by motion.animateFloat(
        initialValue = 360f,
        targetValue = 0f,
        animationSpec = infiniteRepeatable(
            animation = tween(durationMillis = 5400, easing = LinearEasing),
            repeatMode = RepeatMode.Restart,
        ),
        label = "inner_dash_orbit",
    )

    val arcSweep by motion.animateFloat(
        initialValue = 62f,
        targetValue = 266f,
        animationSpec = infiniteRepeatable(
            animation = tween(durationMillis = 1180, easing = FastOutSlowInEasing),
            repeatMode = RepeatMode.Reverse,
        ),
        label = "arc_sweep",
    )

    val signalPing by motion.animateFloat(
        initialValue = 0f,
        targetValue = 1f,
        animationSpec = infiniteRepeatable(
            animation = tween(durationMillis = 2200, easing = FastOutSlowInEasing),
            repeatMode = RepeatMode.Restart,
        ),
        label = "signal_ping",
    )

    val iconSpin by motion.animateFloat(
        initialValue = 0f,
        targetValue = 360f,
        animationSpec = infiniteRepeatable(
            animation = tween(durationMillis = 2500, easing = LinearEasing),
            repeatMode = RepeatMode.Restart,
        ),
        label = "icon_spin",
    )

    val wordmarkBrush = Brush.linearGradient(
        colors = listOf(Color.White, PlatinumTint, IceWhite, LuminousCyan, Color.White),
        start = Offset(x = -260f + (titleShift * 480f), y = 0f),
        end = Offset(x = 460f + (titleShift * 480f), y = 90f),
    )

    val cardShape = RoundedCornerShape(36.dp)
    val dashEffect = remember { PathEffect.dashPathEffect(floatArrayOf(6f, 11f), 0f) }

    Box(
        modifier = modifier
            .fillMaxSize()
            .background(
                brush = Brush.verticalGradient(
                    colorStops = arrayOf(
                        0.0f to MidnightDeep,
                        0.48f to MidnightRoyal,
                        1.0f to MidnightSapphire,
                    ),
                ),
            )
            .testTag("splash_screen"),
    ) {
        // Atmospheric architectural background: aurora glows, radial meridian dot grid & tilted telecom orbits
        Canvas(
            modifier = Modifier
                .fillMaxSize()
                .alpha(backdropFade.value),
        ) {
            val focal = Offset(size.width * 0.5f, size.height * 0.39f)
            val minDim = size.minDimension

            // Primary breathing sapphire spotlight illuminating the floating logo card
            val spotRadius = minDim * 0.64f * auraBreath
            drawCircle(
                brush = Brush.radialGradient(
                    colors = listOf(
                        ElectricAzure.copy(alpha = 0.32f),
                        LuminousCyan.copy(alpha = 0.10f),
                        Color.Transparent,
                    ),
                    center = focal,
                    radius = spotRadius,
                ),
                center = focal,
                radius = spotRadius,
            )

            // Subtle upper-right cyan nebula
            drawCircle(
                brush = Brush.radialGradient(
                    colors = listOf(LuminousCyan.copy(alpha = 0.18f), Color.Transparent),
                    center = Offset(size.width * 0.90f, size.height * 0.08f),
                    radius = minDim * 0.72f,
                ),
                center = Offset(size.width * 0.90f, size.height * 0.08f),
                radius = minDim * 0.72f,
            )

            // Subtle lower-left emerald warmth for chromatic balance
            drawCircle(
                brush = Brush.radialGradient(
                    colors = listOf(VividEmerald.copy(alpha = 0.11f), Color.Transparent),
                    center = Offset(size.width * 0.08f, size.height * 0.90f),
                    radius = minDim * 0.68f,
                ),
                center = Offset(size.width * 0.08f, size.height * 0.90f),
                radius = minDim * 0.68f,
            )

            // Ultra-subtle architectural dot matrix fading smoothly outward from the emblem
            val step = 30.dp.toPx()
            val maxDist = minDim * 0.78f
            val cols = (size.width / step).toInt() + 1
            val rows = (size.height / step).toInt() + 1
            val startX = (size.width - (cols - 1) * step) / 2f
            val startY = (size.height - (rows - 1) * step) / 2f
            for (r in 0 until rows) {
                val py = startY + r * step
                for (c in 0 until cols) {
                    val px = startX + c * step
                    val dist = hypot(px - focal.x, py - focal.y)
                    if (dist < maxDist) {
                        val fade = (1f - dist / maxDist)
                        val dotAlpha = fade * fade * 0.085f
                        drawCircle(
                            color = IceWhite.copy(alpha = dotAlpha),
                            radius = 1.15.dp.toPx(),
                            center = Offset(px, py),
                        )
                    }
                }
            }

            // Quiet concentric architectural horizon rings
            listOf(
                0.34f to 0.075f,
                0.52f to 0.048f,
                0.71f to 0.028f,
            ).forEach { (factor, alpha) ->
                drawCircle(
                    color = Color.White.copy(alpha = alpha),
                    radius = minDim * factor,
                    center = focal,
                    style = Stroke(width = 0.9.dp.toPx()),
                )
            }

            // Tilted executive telecom satellite orbit #1 with gliding luminous bead
            val rx1 = minDim * 0.42f
            val ry1 = minDim * 0.165f
            rotate(degrees = -18f, pivot = focal) {
                drawOval(
                    color = LuminousCyan.copy(alpha = 0.13f),
                    topLeft = Offset(focal.x - rx1, focal.y - ry1),
                    size = Size(rx1 * 2f, ry1 * 2f),
                    style = Stroke(width = 1.dp.toPx()),
                )
                val rad1 = satelliteAngle * (PI / 180.0)
                val sat1 = Offset(
                    focal.x + (cos(rad1) * rx1).toFloat(),
                    focal.y + (sin(rad1) * ry1).toFloat(),
                )
                drawCircle(
                    brush = Brush.radialGradient(
                        colors = listOf(Color.White, LuminousCyan.copy(alpha = 0.5f), Color.Transparent),
                        center = sat1,
                        radius = 7.dp.toPx(),
                    ),
                    radius = 7.dp.toPx(),
                    center = sat1,
                )
                drawCircle(
                    color = Color.White,
                    radius = 2.dp.toPx(),
                    center = sat1,
                )
            }

            // Tilted executive telecom satellite orbit #2 (counter-motion)
            val rx2 = minDim * 0.37f
            val ry2 = minDim * 0.13f
            rotate(degrees = 22f, pivot = focal) {
                drawOval(
                    color = Color.White.copy(alpha = 0.07f),
                    topLeft = Offset(focal.x - rx2, focal.y - ry2),
                    size = Size(rx2 * 2f, ry2 * 2f),
                    style = Stroke(width = 0.85.dp.toPx()),
                )
                val rad2 = (-satelliteAngle + 145f) * (PI / 180.0)
                val sat2 = Offset(
                    focal.x + (cos(rad2) * rx2).toFloat(),
                    focal.y + (sin(rad2) * ry2).toFloat(),
                )
                drawCircle(
                    brush = Brush.radialGradient(
                        colors = listOf(VividEmerald.copy(alpha = 0.9f), Color.Transparent),
                        center = sat2,
                        radius = 5.5.dp.toPx(),
                    ),
                    radius = 5.5.dp.toPx(),
                    center = sat2,
                )
            }
        }

        Column(
            modifier = Modifier
                .fillMaxSize()
                .windowInsetsPadding(WindowInsets.safeDrawing)
                .padding(horizontal = 32.dp, vertical = 24.dp),
            horizontalAlignment = Alignment.CenterHorizontally,
            verticalArrangement = Arrangement.Center,
        ) {
            // Museum-grade pure-white floating squircle logo jewel with dual counter-rotating rims
            Box(
                contentAlignment = Alignment.Center,
                modifier = Modifier
                    .size(190.dp)
                    .alpha(emblemAlpha.value)
                    .scale(emblemScale.value)
                    .offset { IntOffset(0, emblemFloat.dp.roundToPx()) },
            ) {
                // Soft levitation bloom beneath the porcelain card
                Box(
                    modifier = Modifier
                        .size(156.dp)
                        .offset(y = 16.dp)
                        .scale(auraBreath)
                        .background(
                            brush = Brush.radialGradient(
                                colors = listOf(
                                    ElectricAzure.copy(alpha = 0.44f),
                                    LuminousCyan.copy(alpha = 0.14f),
                                    Color.Transparent,
                                ),
                            ),
                            shape = RoundedCornerShape(46.dp),
                        ),
                )

                // Outer frosted glass halo silhouette (counter-rotating)
                Canvas(modifier = Modifier.size(182.dp)) {
                    val stroke = 1.dp.toPx()
                    val corner = CornerRadius(44.dp.toPx(), 44.dp.toPx())
                    rotate(degrees = outerRimRotation) {
                        drawRoundRect(
                            brush = Brush.sweepGradient(
                                colorStops = arrayOf(
                                    0.00f to Color.White.copy(alpha = 0.04f),
                                    0.45f to Color.White.copy(alpha = 0.22f),
                                    0.65f to ElectricAzure.copy(alpha = 0.40f),
                                    1.00f to Color.White.copy(alpha = 0.04f),
                                ),
                            ),
                            topLeft = Offset(stroke / 2f, stroke / 2f),
                            size = Size(size.width - stroke, size.height - stroke),
                            cornerRadius = corner,
                            style = Stroke(width = stroke),
                        )
                    }
                }

                // Inner razor-crisp electric-cyan luminous rim
                Canvas(modifier = Modifier.size(166.dp)) {
                    val stroke = 2.dp.toPx()
                    val corner = CornerRadius(40.dp.toPx(), 40.dp.toPx())
                    rotate(degrees = rimRotation) {
                        drawRoundRect(
                            brush = Brush.sweepGradient(
                                colorStops = arrayOf(
                                    0.00f to Color.White.copy(alpha = 0.10f),
                                    0.52f to ElectricAzure.copy(alpha = 0.38f),
                                    0.78f to LuminousCyan.copy(alpha = 0.92f),
                                    0.93f to Color.White,
                                    1.00f to Color.White.copy(alpha = 0.10f),
                                ),
                            ),
                            topLeft = Offset(stroke / 2f, stroke / 2f),
                            size = Size(size.width - stroke, size.height - stroke),
                            cornerRadius = corner,
                            style = Stroke(width = stroke),
                        )
                    }
                }

                // Crisp pure-white porcelain jewel framing the brand mark
                Surface(
                    modifier = Modifier
                        .size(154.dp)
                        .shadow(
                            elevation = 30.dp,
                            shape = cardShape,
                            ambientColor = LuminousCyan.copy(alpha = 0.36f),
                            spotColor = Color.Black.copy(alpha = 0.58f),
                        )
                        .border(
                            width = 1.2.dp,
                            brush = Brush.verticalGradient(
                                colors = listOf(Color.White, IceWhite.copy(alpha = 0.85f)),
                            ),
                            shape = cardShape,
                        ),
                    shape = cardShape,
                    color = Color.White,
                ) {
                    Box(
                        contentAlignment = Alignment.Center,
                        modifier = Modifier
                            .fillMaxSize()
                            .padding(11.dp),
                    ) {
                        Image(
                            painter = painterResource(R.drawable.img_mubarak_logo_splash),
                            contentDescription = stringResource(R.string.cd_brand_logo),
                            contentScale = ContentScale.Fit,
                            modifier = Modifier
                                .fillMaxSize()
                                .clip(RoundedCornerShape(24.dp)),
                        )

                        // Silky diagonal glass specular highlight gliding across the emblem
                        Canvas(
                            modifier = Modifier
                                .fillMaxSize()
                                .clip(RoundedCornerShape(24.dp)),
                        ) {
                            val startX = size.width * (sheenShift - 0.38f)
                            val endX = size.width * (sheenShift + 0.38f)
                            drawRect(
                                brush = Brush.linearGradient(
                                    colors = listOf(
                                        Color.Transparent,
                                        Color.White.copy(alpha = 0.34f),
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

            Spacer(modifier = Modifier.height(26.dp))

            // Executive luminous wordmark with soft sapphire back-halo
            Box(
                contentAlignment = Alignment.Center,
                modifier = Modifier
                    .alpha(wordmarkAlpha.value)
                    .offset { IntOffset(0, wordmarkSlide.value.roundToInt()) },
            ) {
                Text(
                    text = stringResource(R.string.splash_title),
                    color = LuminousCyan.copy(alpha = 0.22f),
                    style = TextStyle(
                        fontFamily = BrandFontFamily,
                        fontWeight = FontWeight.ExtraBold,
                        fontSize = 31.5.sp,
                        letterSpacing = wordmarkTracking.value.sp,
                    ),
                    textAlign = TextAlign.Center,
                    modifier = Modifier.offset(y = 1.dp),
                )
                Text(
                    text = stringResource(R.string.splash_title),
                    style = TextStyle(
                        brush = wordmarkBrush,
                        fontFamily = BrandFontFamily,
                        fontWeight = FontWeight.ExtraBold,
                        fontSize = 31.sp,
                        letterSpacing = wordmarkTracking.value.sp,
                    ),
                    textAlign = TextAlign.Center,
                )
            }

            Spacer(modifier = Modifier.height(12.dp))

            // Precision horizon glow divider with luminous center pinpoint
            Box(
                contentAlignment = Alignment.Center,
                modifier = Modifier
                    .scale(scaleX = dividerScale.value, scaleY = 1f),
            ) {
                Box(
                    modifier = Modifier
                        .width(76.dp)
                        .height(1.6.dp)
                        .clip(CircleShape)
                        .background(
                            brush = Brush.horizontalGradient(
                                colors = listOf(
                                    Color.Transparent,
                                    LuminousCyan.copy(alpha = 0.85f),
                                    Color.White,
                                    LuminousCyan.copy(alpha = 0.85f),
                                    Color.Transparent,
                                ),
                            ),
                        ),
                )
                Box(
                    modifier = Modifier
                        .size(4.5.dp)
                        .clip(CircleShape)
                        .background(Color.White),
                )
            }

            Spacer(modifier = Modifier.height(42.dp))

            // Watchmaker precision chromatic orbital circular loader with rotating refresh medallion
            Box(
                contentAlignment = Alignment.Center,
                modifier = Modifier
                    .size(120.dp)
                    .alpha(loaderAlpha.value)
                    .scale(loaderScale.value * tapBounce.value),
            ) {
                Canvas(modifier = Modifier.fillMaxSize()) {
                    val center = Offset(size.width / 2f, size.height / 2f)

                    // Subtle expanding radar signal ring
                    val pingRadius = 38.dp.toPx() + (signalPing * 22.dp.toPx())
                    val pingAlpha = (1f - signalPing) * 0.28f
                    drawCircle(
                        color = LuminousCyan.copy(alpha = pingAlpha),
                        radius = pingRadius,
                        center = center,
                        style = Stroke(width = 1.2.dp.toPx()),
                    )

                    // Precision 24-tick chronometer bezel around the outer edge
                    val tickInner = 50.dp.toPx()
                    val tickOuter = 54.dp.toPx()
                    val headAngle = (orbitAngle + arcSweep) % 360f
                    for (i in 0 until 24) {
                        val deg = i * 15f
                        val rawDiff = abs(((deg - headAngle + 540f) % 360f) - 180f)
                        val highlight = (1f - (rawDiff / 65f)).coerceIn(0f, 1f)
                        val isCardinal = (i % 6 == 0)
                        val rad = deg * (PI / 180.0)
                        val rIn = if (isCardinal) tickInner - 1.5.dp.toPx() else tickInner
                        val start = Offset(
                            center.x + (cos(rad) * rIn).toFloat(),
                            center.y + (sin(rad) * rIn).toFloat(),
                        )
                        val end = Offset(
                            center.x + (cos(rad) * tickOuter).toFloat(),
                            center.y + (sin(rad) * tickOuter).toFloat(),
                        )
                        val tickColor = if (highlight > 0.1f) {
                            LuminousCyan.copy(alpha = 0.28f + highlight * 0.65f)
                        } else {
                            Color.White.copy(alpha = if (isCardinal) 0.24f else 0.12f)
                        }
                        drawLine(
                            color = tickColor,
                            start = start,
                            end = end,
                            strokeWidth = if (isCardinal) 1.6.dp.toPx() else 1.dp.toPx(),
                            cap = StrokeCap.Round,
                        )
                    }

                    // Counter-rotating faint inner dashed ring for depth
                    rotate(degrees = innerDashAngle, pivot = center) {
                        drawCircle(
                            color = IceWhite.copy(alpha = 0.20f),
                            radius = 33.5.dp.toPx(),
                            center = center,
                            style = Stroke(width = 1.dp.toPx(), pathEffect = dashEffect),
                        )
                    }

                    // Hairline frosted glass track ring
                    val mainStroke = 3.6.dp.toPx()
                    val mainRadius = 42.dp.toPx()
                    val mainTopLeft = Offset(center.x - mainRadius, center.y - mainRadius)
                    val mainSize = Size(mainRadius * 2f, mainRadius * 2f)
                    drawCircle(
                        color = Color.White.copy(alpha = 0.14f),
                        radius = mainRadius,
                        center = center,
                        style = Stroke(width = mainStroke),
                    )

                    val chromaticGlow = Brush.sweepGradient(
                        colorStops = arrayOf(
                            0.00f to LuminousCyan,
                            0.18f to Color.White,
                            0.38f to VividEmerald,
                            0.62f to WarmGold,
                            0.84f to SoftCoral,
                            1.00f to LuminousCyan,
                        ),
                        center = center,
                    )

                    // Soft trailing aura behind the chromatic comet arc
                    rotate(degrees = orbitAngle - 10f, pivot = center) {
                        drawArc(
                            brush = chromaticGlow,
                            startAngle = 0f,
                            sweepAngle = arcSweep * 0.92f,
                            useCenter = false,
                            topLeft = mainTopLeft,
                            size = mainSize,
                            alpha = 0.34f,
                            style = Stroke(width = mainStroke + 5.5.dp.toPx(), cap = StrokeCap.Round),
                        )
                    }

                    // Razor-crisp multi-color orbiting arc
                    rotate(degrees = orbitAngle, pivot = center) {
                        drawArc(
                            brush = chromaticGlow,
                            startAngle = 0f,
                            sweepAngle = arcSweep,
                            useCenter = false,
                            topLeft = mainTopLeft,
                            size = mainSize,
                            style = Stroke(width = mainStroke, cap = StrokeCap.Round),
                        )
                    }

                    // Brilliant white leading comet bead riding at the arc tip
                    val tipRad = (orbitAngle + arcSweep) * (PI / 180.0)
                    val tip = Offset(
                        center.x + (cos(tipRad) * mainRadius).toFloat(),
                        center.y + (sin(tipRad) * mainRadius).toFloat(),
                    )
                    drawCircle(
                        brush = Brush.radialGradient(
                            colors = listOf(Color.White, LuminousCyan.copy(alpha = 0.72f), Color.Transparent),
                            center = tip,
                            radius = 10.dp.toPx(),
                        ),
                        radius = 10.dp.toPx(),
                        center = tip,
                    )
                    drawCircle(
                        color = Color.White,
                        radius = 2.8.dp.toPx(),
                        center = tip,
                    )
                }

                // Tappable pure-white porcelain medallion with smooth-rotating royal blue refresh icon
                Surface(
                    modifier = Modifier
                        .size(60.dp)
                        .shadow(
                            elevation = 20.dp,
                            shape = CircleShape,
                            ambientColor = LuminousCyan.copy(alpha = 0.38f),
                            spotColor = Color.Black.copy(alpha = 0.50f),
                        )
                        .clip(CircleShape)
                        .clickable(
                            interactionSource = remember { MutableInteractionSource() },
                            indication = ripple(bounded = true, color = BrandRoyalBlue),
                            role = Role.Button,
                            onClick = {
                                view.performHapticFeedback(HapticFeedbackConstants.CLOCK_TICK)
                                scope.launch {
                                    launch {
                                        tapBounce.animateTo(0.86f, tween(80))
                                        tapBounce.animateTo(
                                            1f,
                                            spring(
                                                dampingRatio = Spring.DampingRatioMediumBouncy,
                                                stiffness = Spring.StiffnessMedium,
                                            ),
                                        )
                                    }
                                    tapSpin.animateTo(
                                        targetValue = tapSpin.value + 360f,
                                        animationSpec = tween(480, easing = SilkEase),
                                    )
                                }
                                onRefreshClick()
                            },
                        )
                        .testTag("splash_refresh_button"),
                    shape = CircleShape,
                    color = Color.White,
                    border = BorderStroke(1.4.dp, IceWhite),
                ) {
                    Box(contentAlignment = Alignment.Center) {
                        Icon(
                            imageVector = Icons.Rounded.Refresh,
                            contentDescription = stringResource(R.string.cd_splash_refresh),
                            tint = BrandRoyalBlue,
                            modifier = Modifier
                                .size(27.dp)
                                .rotate(iconSpin + tapSpin.value),
                        )
                    }
                }
            }
        }
    }
}
