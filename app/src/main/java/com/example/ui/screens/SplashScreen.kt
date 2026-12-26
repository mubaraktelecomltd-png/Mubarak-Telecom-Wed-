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
import kotlin.math.cos
import kotlin.math.roundToInt
import kotlin.math.sin

// Executive Midnight Sapphire Palette
private val MidnightDeep = Color(0xFF030D22)
private val MidnightRoyal = Color(0xFF071D48)
private val MidnightSapphire = Color(0xFF0B2F70)
private val ElectricAzure = Color(0xFF2589FF)
private val LuminousCyan = Color(0xFF38BDF8)
private val VividEmerald = Color(0xFF34D399)
private val WarmGold = Color(0xFFFBBF24)
private val SoftCoral = Color(0xFFFB7185)
private val BrandRoyalBlue = Color(0xFF0047AB)
private val IceWhite = Color(0xFFE0F2FE)

private val SilkEase = CubicBezierEasing(0.22f, 1f, 0.36f, 1f)

@Composable
fun SplashScreen(
    onRefreshClick: () -> Unit = {},
    modifier: Modifier = Modifier,
) {
    val view = LocalView.current
    val scope = rememberCoroutineScope()

    // Crisp choreographed entrance
    val emblemAlpha = remember { Animatable(0f) }
    val emblemScale = remember { Animatable(0.84f) }
    val wordmarkAlpha = remember { Animatable(0f) }
    val wordmarkSlide = remember { Animatable(18f) }
    val wordmarkTracking = remember { Animatable(1.5f) }
    val dividerScale = remember { Animatable(0f) }
    val loaderAlpha = remember { Animatable(0f) }
    val loaderScale = remember { Animatable(0.78f) }
    val tapBounce = remember { Animatable(1f) }
    val tapSpin = remember { Animatable(0f) }

    LaunchedEffect(Unit) {
        launch {
            emblemAlpha.animateTo(1f, animationSpec = tween(360, easing = SilkEase))
        }
        launch {
            emblemScale.animateTo(
                targetValue = 1f,
                animationSpec = spring(dampingRatio = 0.74f, stiffness = Spring.StiffnessMediumLow),
            )
        }
        launch {
            loaderAlpha.animateTo(1f, animationSpec = tween(320, easing = SilkEase))
        }
        launch {
            loaderScale.animateTo(
                targetValue = 1f,
                animationSpec = spring(dampingRatio = 0.72f, stiffness = Spring.StiffnessMedium),
            )
        }
        delay(100L)
        launch {
            wordmarkAlpha.animateTo(1f, animationSpec = tween(380, easing = SilkEase))
        }
        launch {
            wordmarkSlide.animateTo(0f, animationSpec = tween(420, easing = SilkEase))
        }
        launch {
            wordmarkTracking.animateTo(-0.25f, animationSpec = tween(560, easing = SilkEase))
        }
        delay(110L)
        dividerScale.animateTo(1f, animationSpec = tween(420, easing = SilkEase))
    }

    val motion = rememberInfiniteTransition(label = "midnight_splash_motion")

    val emblemFloat by motion.animateFloat(
        initialValue = -2.5f,
        targetValue = 2.5f,
        animationSpec = infiniteRepeatable(
            animation = tween(durationMillis = 3200, easing = FastOutSlowInEasing),
            repeatMode = RepeatMode.Reverse,
        ),
        label = "emblem_float",
    )

    val rimRotation by motion.animateFloat(
        initialValue = 0f,
        targetValue = 360f,
        animationSpec = infiniteRepeatable(
            animation = tween(durationMillis = 4800, easing = LinearEasing),
            repeatMode = RepeatMode.Restart,
        ),
        label = "card_rim_rotation",
    )

    val sheenShift by motion.animateFloat(
        initialValue = -0.9f,
        targetValue = 1.9f,
        animationSpec = infiniteRepeatable(
            animation = tween(durationMillis = 3400, easing = FastOutSlowInEasing),
            repeatMode = RepeatMode.Restart,
        ),
        label = "glass_sheen",
    )

    val titleShift by motion.animateFloat(
        initialValue = 0f,
        targetValue = 1f,
        animationSpec = infiniteRepeatable(
            animation = tween(durationMillis = 2800, easing = LinearEasing),
            repeatMode = RepeatMode.Reverse,
        ),
        label = "title_shimmer",
    )

    val orbitAngle by motion.animateFloat(
        initialValue = 0f,
        targetValue = 360f,
        animationSpec = infiniteRepeatable(
            animation = tween(durationMillis = 1500, easing = LinearEasing),
            repeatMode = RepeatMode.Restart,
        ),
        label = "primary_orbit",
    )

    val arcSweep by motion.animateFloat(
        initialValue = 56f,
        targetValue = 262f,
        animationSpec = infiniteRepeatable(
            animation = tween(durationMillis = 1150, easing = FastOutSlowInEasing),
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
            animation = tween(durationMillis = 2400, easing = LinearEasing),
            repeatMode = RepeatMode.Restart,
        ),
        label = "icon_spin",
    )

    val wordmarkBrush = Brush.linearGradient(
        colors = listOf(Color.White, IceWhite, LuminousCyan, Color.White),
        start = Offset(x = -220f + (titleShift * 420f), y = 0f),
        end = Offset(x = 460f + (titleShift * 420f), y = 90f),
    )

    val cardShape = RoundedCornerShape(36.dp)

    Box(
        modifier = modifier
            .fillMaxSize()
            .background(
                brush = Brush.verticalGradient(
                    colorStops = arrayOf(
                        0.0f to MidnightDeep,
                        0.50f to MidnightRoyal,
                        1.0f to MidnightSapphire,
                    ),
                ),
            )
            .testTag("splash_screen"),
    ) {
        // Atmospheric deep-space aurora glows & restrained architectural horizon rings
        Canvas(modifier = Modifier.fillMaxSize()) {
            val focal = Offset(size.width * 0.5f, size.height * 0.40f)

            // Center sapphire backlight making the white logo card pop effortlessly
            drawCircle(
                brush = Brush.radialGradient(
                    colors = listOf(
                        ElectricAzure.copy(alpha = 0.28f),
                        LuminousCyan.copy(alpha = 0.08f),
                        Color.Transparent,
                    ),
                    center = focal,
                    radius = size.minDimension * 0.62f,
                ),
                center = focal,
                radius = size.minDimension * 0.62f,
            )

            // Soft top-right luminous azure nebula
            drawCircle(
                brush = Brush.radialGradient(
                    colors = listOf(LuminousCyan.copy(alpha = 0.16f), Color.Transparent),
                    center = Offset(size.width * 0.92f, size.height * 0.08f),
                    radius = size.minDimension * 0.72f,
                ),
                center = Offset(size.width * 0.92f, size.height * 0.08f),
                radius = size.minDimension * 0.72f,
            )

            // Soft bottom-left emerald-cyan warmth
            drawCircle(
                brush = Brush.radialGradient(
                    colors = listOf(VividEmerald.copy(alpha = 0.10f), Color.Transparent),
                    center = Offset(size.width * 0.08f, size.height * 0.92f),
                    radius = size.minDimension * 0.68f,
                ),
                center = Offset(size.width * 0.08f, size.height * 0.92f),
                radius = size.minDimension * 0.68f,
            )

            // Ultra-refined concentric signal lines (quiet & architectural)
            listOf(
                0.33f to 0.07f,
                0.50f to 0.045f,
                0.68f to 0.025f,
            ).forEach { (factor, alpha) ->
                drawCircle(
                    color = Color.White.copy(alpha = alpha),
                    radius = size.minDimension * factor,
                    center = focal,
                    style = Stroke(width = 1.dp.toPx()),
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
            // Pure-white floating squircle logo jewel with rotating electric-cyan rim glow
            Box(
                contentAlignment = Alignment.Center,
                modifier = Modifier
                    .size(174.dp)
                    .alpha(emblemAlpha.value)
                    .scale(emblemScale.value)
                    .offset { IntOffset(0, emblemFloat.dp.roundToPx()) },
            ) {
                // Intense soft azure bloom beneath the floating card
                Box(
                    modifier = Modifier
                        .size(152.dp)
                        .offset(y = 14.dp)
                        .background(
                            brush = Brush.radialGradient(
                                colors = listOf(
                                    ElectricAzure.copy(alpha = 0.42f),
                                    Color.Transparent,
                                ),
                            ),
                            shape = RoundedCornerShape(42.dp),
                        ),
                )

                // Razor-thin orbiting luminous rim around the squircle silhouette
                Canvas(modifier = Modifier.size(166.dp)) {
                    val stroke = 2.dp.toPx()
                    val corner = CornerRadius(40.dp.toPx(), 40.dp.toPx())
                    rotate(degrees = rimRotation) {
                        drawRoundRect(
                            brush = Brush.sweepGradient(
                                colorStops = arrayOf(
                                    0.00f to Color.White.copy(alpha = 0.12f),
                                    0.55f to ElectricAzure.copy(alpha = 0.35f),
                                    0.80f to LuminousCyan.copy(alpha = 0.90f),
                                    0.94f to Color.White,
                                    1.00f to Color.White.copy(alpha = 0.12f),
                                ),
                            ),
                            topLeft = Offset(stroke / 2f, stroke / 2f),
                            size = Size(size.width - stroke, size.height - stroke),
                            cornerRadius = corner,
                            style = Stroke(width = stroke),
                        )
                    }
                }

                // Crisp pure-white porcelain card matching the logo naturally
                Surface(
                    modifier = Modifier
                        .size(154.dp)
                        .shadow(
                            elevation = 28.dp,
                            shape = cardShape,
                            ambientColor = LuminousCyan.copy(alpha = 0.32f),
                            spotColor = Color.Black.copy(alpha = 0.55f),
                        )
                        .border(
                            width = 1.dp,
                            color = Color.White.copy(alpha = 0.95f),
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

                        // Delicate silky glass specular glint
                        Canvas(
                            modifier = Modifier
                                .fillMaxSize()
                                .clip(RoundedCornerShape(24.dp)),
                        ) {
                            val startX = size.width * (sheenShift - 0.35f)
                            val endX = size.width * (sheenShift + 0.35f)
                            drawRect(
                                brush = Brush.linearGradient(
                                    colors = listOf(
                                        Color.Transparent,
                                        Color.White.copy(alpha = 0.28f),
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

            // High-contrast luminous white wordmark
            Text(
                text = stringResource(R.string.splash_title),
                style = TextStyle(
                    brush = wordmarkBrush,
                    fontFamily = BrandFontFamily,
                    fontWeight = FontWeight.ExtraBold,
                    fontSize = 30.sp,
                    letterSpacing = wordmarkTracking.value.sp,
                ),
                textAlign = TextAlign.Center,
                modifier = Modifier
                    .alpha(wordmarkAlpha.value)
                    .offset { IntOffset(0, wordmarkSlide.value.roundToInt()) },
            )

            Spacer(modifier = Modifier.height(10.dp))

            // Glowing horizon accent line
            Box(
                modifier = Modifier
                    .width(56.dp)
                    .height(2.dp)
                    .scale(scaleX = dividerScale.value, scaleY = 1f)
                    .clip(CircleShape)
                    .background(
                        brush = Brush.horizontalGradient(
                            colors = listOf(
                                Color.Transparent,
                                LuminousCyan.copy(alpha = 0.90f),
                                Color.White.copy(alpha = 0.95f),
                                LuminousCyan.copy(alpha = 0.90f),
                                Color.Transparent,
                            ),
                        ),
                    ),
            )

            Spacer(modifier = Modifier.height(44.dp))

            // Ultra-clean luminous chromatic orbital loader button
            Box(
                contentAlignment = Alignment.Center,
                modifier = Modifier
                    .size(106.dp)
                    .alpha(loaderAlpha.value)
                    .scale(loaderScale.value * tapBounce.value),
            ) {
                Canvas(modifier = Modifier.fillMaxSize()) {
                    val center = Offset(size.width / 2f, size.height / 2f)

                    // Subtle expanding white-cyan signal ping
                    val pingRadius = 35.dp.toPx() + (signalPing * 18.dp.toPx())
                    val pingAlpha = (1f - signalPing) * 0.26f
                    drawCircle(
                        color = LuminousCyan.copy(alpha = pingAlpha),
                        radius = pingRadius,
                        center = center,
                        style = Stroke(width = 1.2.dp.toPx()),
                    )

                    // Hairline frosted glass track ring
                    val mainStroke = 3.5.dp.toPx()
                    val mainRadius = 40.dp.toPx()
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
                            0.20f to Color.White,
                            0.40f to VividEmerald,
                            0.62f to WarmGold,
                            0.84f to SoftCoral,
                            1.00f to LuminousCyan,
                        ),
                        center = center,
                    )

                    // Soft trailing aura behind the arc for true luminous glow on dark navy
                    rotate(degrees = orbitAngle - 12f, pivot = center) {
                        drawArc(
                            brush = chromaticGlow,
                            startAngle = 0f,
                            sweepAngle = arcSweep * 0.90f,
                            useCenter = false,
                            topLeft = mainTopLeft,
                            size = mainSize,
                            alpha = 0.30f,
                            style = Stroke(width = mainStroke + 5.dp.toPx(), cap = StrokeCap.Round),
                        )
                    }

                    // Razor-crisp primary multi-color orbiting arc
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

                    // Brilliant white leading bead riding at the arc tip
                    val tipRad = (orbitAngle + arcSweep) * (PI / 180.0)
                    val tip = Offset(
                        center.x + (cos(tipRad) * mainRadius).toFloat(),
                        center.y + (sin(tipRad) * mainRadius).toFloat(),
                    )
                    drawCircle(
                        brush = Brush.radialGradient(
                            colors = listOf(Color.White, LuminousCyan.copy(alpha = 0.70f), Color.Transparent),
                            center = tip,
                            radius = 9.5.dp.toPx(),
                        ),
                        radius = 9.5.dp.toPx(),
                        center = tip,
                    )
                    drawCircle(
                        color = Color.White,
                        radius = 2.6.dp.toPx(),
                        center = tip,
                    )
                }

                // Tappable crisp white medallion with smooth-rotating royal blue refresh icon
                Surface(
                    modifier = Modifier
                        .size(58.dp)
                        .shadow(
                            elevation = 18.dp,
                            shape = CircleShape,
                            ambientColor = LuminousCyan.copy(alpha = 0.35f),
                            spotColor = Color.Black.copy(alpha = 0.45f),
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
                                        tapBounce.animateTo(0.88f, tween(80))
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
                    border = BorderStroke(1.2.dp, IceWhite),
                ) {
                    Box(contentAlignment = Alignment.Center) {
                        Icon(
                            imageVector = Icons.Rounded.Refresh,
                            contentDescription = stringResource(R.string.cd_splash_refresh),
                            tint = BrandRoyalBlue,
                            modifier = Modifier
                                .size(26.dp)
                                .rotate(iconSpin + tapSpin.value),
                        )
                    }
                }
            }
        }
    }
}
