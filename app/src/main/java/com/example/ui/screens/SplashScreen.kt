package com.example.ui.screens

import android.view.HapticFeedbackConstants
import androidx.compose.animation.core.Animatable
import androidx.compose.animation.core.FastOutSlowInEasing
import androidx.compose.animation.core.LinearEasing
import androidx.compose.animation.core.RepeatMode
import androidx.compose.animation.core.animateFloat
import androidx.compose.animation.core.infiniteRepeatable
import androidx.compose.animation.core.rememberInfiniteTransition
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
import androidx.compose.runtime.getValue
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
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
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import coil.compose.AsyncImage
import com.example.R
import kotlinx.coroutines.launch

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

    val infiniteTransition = rememberInfiniteTransition(label = "splash_anim")

    val pulseScale by infiniteTransition.animateFloat(
        initialValue = 0.97f,
        targetValue = 1.03f,
        animationSpec = infiniteRepeatable(
            animation = tween(durationMillis = 1500, easing = FastOutSlowInEasing),
            repeatMode = RepeatMode.Reverse,
        ),
        label = "logo_scale",
    )

    val ringRotation by infiniteTransition.animateFloat(
        initialValue = 0f,
        targetValue = 360f,
        animationSpec = infiniteRepeatable(
            animation = tween(durationMillis = 3400, easing = LinearEasing),
            repeatMode = RepeatMode.Restart,
        ),
        label = "ring_rotation",
    )

    val iconAmbientRotation by infiniteTransition.animateFloat(
        initialValue = 0f,
        targetValue = 360f,
        animationSpec = infiniteRepeatable(
            animation = tween(durationMillis = 2400, easing = LinearEasing),
            repeatMode = RepeatMode.Restart,
        ),
        label = "refresh_icon_rotation",
    )

    // Extra crisp spin boost on user tap
    val tapSpinBoost = remember { Animatable(0f) }

    // Smoothly shifts the gradient colors across "Mubarak Telecom"
    val titleShift by infiniteTransition.animateFloat(
        initialValue = 0f,
        targetValue = 1f,
        animationSpec = infiniteRepeatable(
            animation = tween(durationMillis = 2200, easing = LinearEasing),
            repeatMode = RepeatMode.Reverse,
        ),
        label = "title_gradient_shift",
    )

    val titleBrush = Brush.linearGradient(
        colors = listOf(
            Color(0xFF059669), // Emerald
            Color(0xFF0073E6), // Electric Blue
            Color(0xFF003B95), // Royal Navy Blue
        ),
        start = Offset(x = -120f + (titleShift * 260f), y = 0f),
        end = Offset(x = 420f + (titleShift * 260f), y = 100f),
    )

    Box(
        modifier = modifier
            .fillMaxSize()
            .background(Color.White)
            .testTag("splash_screen"),
    ) {
        // Subtle crisp white-on-white geometric diamond lattice background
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
                        0 -> Color(0xFFF3F6FA)
                        1 -> Color(0xFFEBF1F8)
                        2 -> Color(0xFFF8FAFC)
                        else -> Color(0xFFF1F5F9)
                    }
                    val diamond = Path().apply {
                        moveTo(cx, cy - tileH * 0.5f)
                        lineTo(cx + tileW * 0.5f, cy)
                        lineTo(cx, cy + tileH * 0.5f)
                        lineTo(cx - tileW * 0.5f, cy)
                        close()
                    }
                    drawPath(path = diamond, color = shade.copy(alpha = 0.72f))
                }
            }

            // Soft radial center glow so the logo & title stand out cleanly
            drawCircle(
                brush = Brush.radialGradient(
                    colors = listOf(
                        Color.White.copy(alpha = 0.92f),
                        Color.White.copy(alpha = 0.0f),
                    ),
                    center = Offset(size.width / 2f, size.height * 0.48f),
                    radius = size.minDimension * 0.68f,
                ),
                center = Offset(size.width / 2f, size.height * 0.48f),
                radius = size.minDimension * 0.68f,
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
            // Circular logo with rotating multi-color gradient halo
            Box(
                contentAlignment = Alignment.Center,
                modifier = Modifier.size(196.dp),
            ) {
                Canvas(modifier = Modifier.size(182.dp)) {
                    rotate(degrees = ringRotation) {
                        drawArc(
                            brush = Brush.sweepGradient(
                                colors = listOf(
                                    Color(0xFF0047AB),
                                    Color(0xFF06B6D4),
                                    Color(0xFF10B981),
                                    Color.Transparent,
                                    Color(0xFF0047AB),
                                ),
                            ),
                            startAngle = 0f,
                            sweepAngle = 360f,
                            useCenter = false,
                            style = Stroke(
                                width = 3.5.dp.toPx(),
                                cap = StrokeCap.Round,
                            ),
                        )
                    }
                }

                Box(
                    modifier = Modifier
                        .size(160.dp)
                        .scale(pulseScale)
                        .shadow(
                            elevation = 16.dp,
                            shape = CircleShape,
                            ambientColor = Color(0xFF0047AB).copy(alpha = 0.22f),
                            spotColor = Color(0xFF0047AB).copy(alpha = 0.28f),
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

            Spacer(modifier = Modifier.height(30.dp))

            // Animated gradient brand name (no extra subtitle or badge text)
            Text(
                text = stringResource(R.string.splash_title),
                style = TextStyle(
                    brush = titleBrush,
                    fontSize = 32.sp,
                    fontWeight = FontWeight.ExtraBold,
                    letterSpacing = 0.5.sp,
                    fontFamily = MaterialTheme.typography.headlineMedium.fontFamily,
                ),
                textAlign = TextAlign.Center,
            )

            Spacer(modifier = Modifier.height(44.dp))

            // Clean circular rotating refresh arrow button (tap to refresh immediately)
            Surface(
                modifier = Modifier
                    .size(60.dp)
                    .shadow(
                        elevation = 10.dp,
                        shape = CircleShape,
                        ambientColor = Color(0xFF0047AB).copy(alpha = 0.20f),
                        spotColor = Color(0xFF0047AB).copy(alpha = 0.24f),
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
                                    animationSpec = tween(durationMillis = 550, easing = FastOutSlowInEasing),
                                )
                            }
                            onRefreshClick()
                        },
                    )
                    .testTag("splash_refresh_button"),
                shape = CircleShape,
                color = Color.White,
                border = BorderStroke(1.5.dp, Color(0xFFDBEAFE)),
            ) {
                Box(contentAlignment = Alignment.Center) {
                    Icon(
                        imageVector = Icons.Rounded.Refresh,
                        contentDescription = stringResource(R.string.cd_splash_refresh),
                        tint = Color(0xFF0047AB),
                        modifier = Modifier
                            .size(30.dp)
                            .rotate(iconAmbientRotation + tapSpinBoost.value),
                    )
                }
            }
        }
    }
}
