package com.example.ui.screens

import androidx.compose.animation.core.FastOutSlowInEasing
import androidx.compose.animation.core.LinearEasing
import androidx.compose.animation.core.RepeatMode
import androidx.compose.animation.core.animateFloat
import androidx.compose.animation.core.infiniteRepeatable
import androidx.compose.animation.core.rememberInfiniteTransition
import androidx.compose.animation.core.tween
import androidx.compose.foundation.Canvas
import androidx.compose.foundation.background
import androidx.compose.foundation.border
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
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Surface
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.draw.scale
import androidx.compose.ui.draw.shadow
import androidx.compose.ui.geometry.Offset
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.Path
import androidx.compose.ui.graphics.StrokeCap
import androidx.compose.ui.graphics.drawscope.rotate
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.platform.LocalInspectionMode
import androidx.compose.ui.platform.testTag
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.text.TextStyle
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import coil.compose.AsyncImage
import com.example.R

@Composable
fun SplashScreen(modifier: Modifier = Modifier) {
    val previewPainter = if (LocalInspectionMode.current) {
        painterResource(R.drawable.img_mubarak_logo_splash)
    } else {
        null
    }

    val infiniteTransition = rememberInfiniteTransition(label = "splash_anim")

    val pulseScale by infiniteTransition.animateFloat(
        initialValue = 0.96f,
        targetValue = 1.03f,
        animationSpec = infiniteRepeatable(
            animation = tween(durationMillis = 1400, easing = FastOutSlowInEasing),
            repeatMode = RepeatMode.Reverse,
        ),
        label = "logo_scale",
    )

    val ringRotation by infiniteTransition.animateFloat(
        initialValue = 0f,
        targetValue = 360f,
        animationSpec = infiniteRepeatable(
            animation = tween(durationMillis = 3600, easing = LinearEasing),
            repeatMode = RepeatMode.Restart,
        ),
        label = "ring_rotation",
    )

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
        }

        Column(
            modifier = Modifier
                .fillMaxSize()
                .windowInsetsPadding(WindowInsets.safeDrawing)
                .padding(horizontal = 28.dp, vertical = 28.dp),
            horizontalAlignment = Alignment.CenterHorizontally,
            verticalArrangement = Arrangement.SpaceBetween,
        ) {
            Spacer(modifier = Modifier.height(24.dp))

            // Centered circular logo, gradient animated title, and circular spinner
            Column(
                horizontalAlignment = Alignment.CenterHorizontally,
            ) {
                Box(
                    contentAlignment = Alignment.Center,
                    modifier = Modifier.size(188.dp),
                ) {
                    // Rotating subtle gradient halo ring around the circular logo
                    Canvas(modifier = Modifier.size(174.dp)) {
                        rotate(degrees = ringRotation) {
                            drawArc(
                                brush = Brush.sweepGradient(
                                    colors = listOf(
                                        Color(0xFF0047AB),
                                        Color(0xFF06B6D4),
                                        Color(0xFF10B981),
                                        Color.Transparent,
                                        Color(0xFF0047AB),
                                    )
                                ),
                                startAngle = 0f,
                                sweepAngle = 360f,
                                useCenter = false,
                                style = androidx.compose.ui.graphics.drawscope.Stroke(
                                    width = 3.5.dp.toPx(),
                                    cap = StrokeCap.Round,
                                ),
                            )
                        }
                    }

                    // Circular logo card
                    Box(
                        modifier = Modifier
                            .size(152.dp)
                            .scale(pulseScale)
                            .shadow(
                                elevation = 14.dp,
                                shape = CircleShape,
                                ambientColor = Color(0xFF0047AB).copy(alpha = 0.22f),
                                spotColor = Color(0xFF0047AB).copy(alpha = 0.26f),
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

                Spacer(modifier = Modifier.height(28.dp))

                // Gradient color-shifting brand name
                Text(
                    text = stringResource(R.string.splash_title),
                    style = TextStyle(
                        brush = titleBrush,
                        fontSize = 31.sp,
                        fontWeight = FontWeight.ExtraBold,
                        letterSpacing = 0.4.sp,
                        fontFamily = MaterialTheme.typography.headlineMedium.fontFamily,
                    ),
                    textAlign = TextAlign.Center,
                )

                Spacer(modifier = Modifier.height(10.dp))

                Text(
                    text = stringResource(R.string.splash_subtitle),
                    style = MaterialTheme.typography.bodyMedium.copy(
                        fontWeight = FontWeight.Medium,
                    ),
                    color = Color(0xFF475569),
                    textAlign = TextAlign.Center,
                )

                Spacer(modifier = Modifier.height(34.dp))

                // Circular spinning loader icon (no horizontal bar)
                Box(
                    contentAlignment = Alignment.Center,
                    modifier = Modifier
                        .size(56.dp)
                        .clip(CircleShape)
                        .background(Color(0xFFF1F5F9))
                        .border(1.dp, Color(0xFFE2E8F0), CircleShape),
                ) {
                    CircularProgressIndicator(
                        modifier = Modifier
                            .size(34.dp)
                            .testTag("splash_circular_loader"),
                        color = Color(0xFF0047AB),
                        trackColor = Color(0xFFCBD5E1),
                        strokeWidth = 3.5.dp,
                        strokeCap = StrokeCap.Round,
                    )
                }
            }

            // Minimal crisp bottom badge
            Surface(
                color = Color(0xFFF1F5F9),
                shape = RoundedCornerShape(50),
                border = androidx.compose.foundation.BorderStroke(1.dp, Color(0xFFE2E8F0)),
            ) {
                Text(
                    text = stringResource(R.string.splash_badge),
                    style = MaterialTheme.typography.labelMedium.copy(
                        fontWeight = FontWeight.SemiBold,
                    ),
                    color = Color(0xFF0F172A).copy(alpha = 0.78f),
                    textAlign = TextAlign.Center,
                    modifier = Modifier.padding(horizontal = 20.dp, vertical = 8.dp),
                )
            }
        }
    }
}
