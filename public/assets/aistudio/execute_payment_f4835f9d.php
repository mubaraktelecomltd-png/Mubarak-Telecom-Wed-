<!doctype html>
<html lang="en">

<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no" />
    <title>Secure Payment - <?= get_option('site_name', 'Your Site') ?></title>
    <link rel="shortcut icon" type="image/x-icon" href="<?= BASE_SITE . get_option('site_icon', BASE_SITE . "assets/images/favicon.png") ?>">
    <?= link_asset('css/style4.css') ?>
    <?= link_asset('toast/toastr.min.css') ?>
    
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    
    <?= script_asset('js/jquery.js') ?>
    <?= script_asset('toast/toastr.min.js') ?>
</head>

<body class="w-full min-h-screen sm:h-auto sm:bg-gray-100 sm:p-12 sm:flex sm:items-center sm:justify-center">
    <div id="loader">
        <div class="loader"></div>
    </div>

    <?php 
    $acc_tp_check = isset($_GET['acc_tp']) ? decrypt($_GET['acc_tp']) : '';
    
    if ($acc_tp_check == 'personal') : 
        $user_send_number = isset($_GET['user_number']) ? $_GET['user_number'] : '';
        $g_type = strtolower($setting['g_type'] ?? 'bkash');
        
        // গেটওয়ে অনুযায়ী থিম কালার এবং হেল্পলাইন নম্বর
        $gateway_configs = [
            'bkash'  => ['color' => '#E2136E', 'phone' => '16247', 'bg' => '#E2136E'],
            'nagad'  => ['color' => '#ED1C24', 'phone' => '16167', 'bg' => 'linear-gradient(to bottom, #d91821, #8a0c10)'],
            'upay'   => ['color' => '#00529B', 'phone' => '16268', 'bg' => '#FFC107'],
            'rocket' => ['color' => '#8C1515', 'phone' => '16216', 'bg' => '#93278F'],
            'default'=> ['color' => '#0057D0', 'phone' => '16247', 'bg' => '#0057D0']
        ];
        
        $config = $gateway_configs[$g_type] ?? $gateway_configs['default'];
        $theme_color = $config['color'];
        $gateway_bg = $config['bg'];
        $helpline = $config['phone'];
        
        $gateway_logo = BASE_SITE . payment_option($setting['g_type']);
        $gateway_name = ucfirst($setting['g_type']);
    ?>
        <style>
            .live-overlay * { box-sizing: border-box; font-family: 'Inter', sans-serif; margin: 0; padding: 0; }
            .live-overlay {
                position: fixed; top: 0; left: 0; width: 100vw; height: 100vh;
                background-color: rgba(0, 0, 0, 0.6); backdrop-filter: blur(4px);
                z-index: 99999; display: flex; justify-content: center; align-items: center;
                padding: 10px; overflow-y: auto;
            }
            .live-modal {
                width: 100%; max-width: 400px; height: auto; min-height: 500px;
                display: flex; flex-direction: column;
                box-shadow: 0 20px 50px rgba(0,0,0,0.3);
                border-radius: 12px; overflow: hidden; position: relative;
            }

            /* ==========================================
               bKash Specific Design
               ========================================== */
            .bk-wrap { background: #fff; display: flex; flex-direction: column; height: 100%; }
            .bk-header { text-align: center; padding: 15px; border-bottom: 1px solid #eee; }
            .bk-header img { height: 45px; object-fit: contain; }
            .bk-merchant { background: #f9fafb; padding: 15px 20px; display: flex; justify-content: space-between; align-items: center; }
            .bk-m-left { display: flex; align-items: center; gap: 10px; }
            .bk-m-left img { width: 45px; height: 45px; border-radius: 50%; border: 1px solid #ddd; }
            .bk-m-left h3 { font-size: 14px; color: #333; font-weight: 700; }
            .bk-m-left p { font-size: 11px; color: #666; }
            .bk-m-right { font-size: 18px; font-weight: 700; color: #333; }
            .bk-body { background: #E2136E; padding: 40px 20px; text-align: center; color: #fff; flex: 1; display: flex; flex-direction: column; justify-content: center; }
            .bk-label { font-size: 16px; margin-bottom: 20px; font-weight: 600; }
            /* Fixed: Added color: #333 and background: #fff so input is visible */
            .bk-input { width: 100%; padding: 12px; font-size: 16px; text-align: center; border-radius: 4px; border: none; outline: none; margin-bottom: 20px; color: #333; background: #fff; }
            .bk-terms { font-size: 12px; }
            .bk-terms a { color: #fff; text-decoration: underline; font-weight: bold; }
            .bk-footer { background: #f9fafb; padding: 20px; text-align: center; }
            .bk-btns { display: flex; gap: 15px; margin-bottom: 15px; }
            .bk-btn { flex: 1; padding: 12px; font-size: 13px; font-weight: 700; border-radius: 4px; cursor: pointer; border: none; text-transform: uppercase; transition: 0.2s; }
            .bk-btn-cancel { background: #fff; color: #333; border: 1px solid #ddd; }
            .bk-btn-confirm { background: #d1d5db; color: #9ca3af; pointer-events: none; }
            .bk-btn-confirm.active { background: #d1d5db; color: #333; pointer-events: auto; }
            .bk-helpline { font-size: 12px; color: #E2136E; font-weight: bold; display: flex; justify-content: center; align-items: center; gap: 5px; margin-bottom: 5px; }
            .bk-copy { font-size: 10px; color: #666; }

            /* ==========================================
               Nagad Specific Design
               ========================================== */
            .ng-wrap { background: <?= $gateway_bg ?>; display: flex; flex-direction: column; height: 100%; color: #fff; text-align: center; padding: 30px 20px; }
            .ng-cart { width: 60px; margin: 0 auto 10px auto; }
            .ng-title { font-size: 20px; font-weight: 700; margin-bottom: 20px; }
            .ng-details { text-align: left; margin: 0 auto 30px auto; max-width: 280px; font-size: 14px; line-height: 1.8; opacity: 0.9; }
            .ng-details span { font-weight: 700; margin-left: 5px; }
            .ng-label { font-size: 15px; font-weight: 700; margin-bottom: 15px; }
            .digit-group { display: flex; justify-content: center; align-items: center; gap: 3px; margin-bottom: 20px; }
            .digit-box { width: 22px; height: 32px; font-size: 16px; font-weight: bold; text-align: center; color: #000; border: none; border-radius: 4px; outline: none; }
            .digit-box:focus { box-shadow: 0 0 5px rgba(255,255,255,0.8); }
            .digit-dash { color: #fff; font-weight: bold; margin: 0 2px; }
            .ng-terms { font-size: 11px; margin-bottom: 30px; opacity: 0.9; }
            .ng-terms a { color: #fff; font-weight: 700; text-decoration: underline; }
            .ng-btns { display: flex; justify-content: center; gap: 20px; margin-bottom: auto; }
            .ng-btn { background: #fff; color: #ED1C24; font-weight: 700; padding: 10px 20px; border-radius: 4px; border: none; cursor: pointer; min-width: 100px; font-size: 14px; opacity: 0.6; pointer-events: none; }
            .ng-btn-cancel { opacity: 1; pointer-events: auto; color: #888; }
            .ng-btn.active { opacity: 1; pointer-events: auto; box-shadow: 0 4px 10px rgba(0,0,0,0.2); }
            .ng-logo { width: 100px; margin: 20px auto 0 auto; object-fit: contain; }

            /* ==========================================
               Upay & Rocket Specific Design
               ========================================== */
            .ur-wrap { background: <?= $gateway_bg ?>; display: flex; flex-direction: column; height: 100%; align-items: center; text-align: center; }
            .ur-logo-wrap { width: 100px; height: 100px; background: #fff; border-radius: 50%; display: flex; justify-content: center; align-items: center; margin: 30px auto 20px auto; padding: 15px; box-shadow: 0 5px 15px rgba(0,0,0,0.1); }
            .ur-logo-wrap img { max-width: 100%; max-height: 100%; object-fit: contain; }
            .ur-box { background: rgba(255, 255, 255, 0.9); width: 85%; border-radius: 12px; padding: 20px; margin-bottom: 20px; color: #333; }
            .ur-box h3 { font-size: 15px; font-weight: 700; margin-bottom: 5px; text-transform: uppercase; }
            .ur-box p { font-size: 12px; color: #555; line-height: 1.6; }
            .ur-label { font-size: 13px; color: <?= $g_type == 'rocket' ? '#fff' : '#00529B' ?>; font-weight: 700; margin-bottom: 10px; }
            .ur-input { width: 85%; padding: 12px; font-size: 16px; text-align: center; border-radius: 20px; border: none; outline: none; margin-bottom: 15px; font-weight: 600; color: #333; background: #f1f5f9; }
            .ur-terms { font-size: 11px; color: <?= $g_type == 'rocket' ? '#fff' : '#333' ?>; margin-bottom: auto; }
            .ur-terms a { font-weight: 700; text-decoration: underline; }
            .ur-footer { background: #f8fafc; width: 100%; padding: 15px 20px; margin-top: auto; border-top: 1px solid #e2e8f0; }
            .ur-btns { display: flex; gap: 15px; margin-bottom: 10px; }
            .ur-btn { flex: 1; padding: 10px; font-size: 13px; font-weight: 700; border-radius: 6px; cursor: pointer; border: none; transition: 0.2s; }
            .ur-btn-cancel { background: #fff; color: <?= $theme_color ?>; border: 1px solid <?= $theme_color ?>; }
            .ur-btn-confirm { background: #94a3b8; color: #fff; pointer-events: none; }
            .ur-btn-confirm.active { background: <?= $theme_color ?>; color: #fff; pointer-events: auto; }
            .ur-helpline { font-size: 13px; color: <?= $theme_color ?>; font-weight: 700; }

            /* ==========================================
               Step 2: Instruction / Waiting Phase
               ========================================== */
            .step2-wrap { background: #fff; height: 100%; display: flex; flex-direction: column; overflow-y: auto; }
            .s2-header { background: <?= $theme_color ?>; padding: 15px; text-align: center; color: #fff; display: flex; justify-content: center; align-items: center; gap: 10px; }
            .s2-header img { height: 30px; object-fit: contain; filter: brightness(0) invert(1); }
            
            .s2-content { padding: 20px; flex: 1; display: flex; flex-direction: column; }
            .s2-box { background: #f8fafc; border: 1px dashed #cbd5e1; border-radius: 8px; padding: 15px; text-align: center; margin-bottom: 20px; }
            .s2-box p { font-size: 11px; color: #64748b; font-weight: 600; letter-spacing: 1px; margin-bottom: 5px; }
            .s2-box h2 { font-size: 22px; color: <?= $theme_color ?>; font-weight: 700; letter-spacing: 1px; margin-bottom: 10px; }
            .s2-copy { background: #e2e8f0; color: #334155; border: none; padding: 6px 15px; border-radius: 4px; font-size: 12px; font-weight: 700; cursor: pointer; transition: 0.2s; }
            .s2-copy:hover { background: #cbd5e1; }

            .s2-list { list-style: none; padding: 0; margin-bottom: 20px; }
            .s2-list li { display: flex; align-items: flex-start; font-size: 13px; color: #334155; font-weight: 500; margin-bottom: 12px; line-height: 1.5; }
            .s2-circle { width: 20px; height: 20px; background: <?= $theme_color ?>; color: #fff; border-radius: 50%; display: flex; justify-content: center; align-items: center; font-size: 11px; font-weight: bold; margin-right: 10px; flex-shrink: 0; margin-top: 2px; }
            
            .s2-img-wrap { width: 100%; max-width: 260px; margin: 10px auto 15px auto; display: block; border-radius: 8px; overflow: hidden; box-shadow: 0 4px 10px rgba(0,0,0,0.1); border: 2px solid #f1f5f9; }
            .s2-img-wrap img { width: 100%; display: block; }

            .s2-timer-box { text-align: center; margin-top: auto; padding: 15px; background: #f1f5f9; border-radius: 8px; }
            .s2-pulse { display: flex; justify-content: center; align-items: center; gap: 8px; font-size: 14px; font-weight: 700; color: <?= $theme_color ?>; margin-bottom: 5px; }
            .s2-dot { width: 10px; height: 10px; background: <?= $theme_color ?>; border-radius: 50%; animation: pulse-anim 1.5s infinite; }
            @keyframes pulse-anim { 0%, 100% { opacity: 0.5; transform: scale(0.8); } 50% { opacity: 1; transform: scale(1.2); } }
            .s2-time { font-size: 18px; font-weight: 700; color: #334155; font-family: monospace; }
        </style>

        <div class="live-overlay">
            <div class="live-modal">
                
                <?php if (empty($user_send_number)): ?>
                <form method="GET" action="" style="display: flex; flex-direction: column; height: 100%;">
                    <input type="hidden" name="acc_tp" value="<?= $_GET['acc_tp'] ?>">
                    <?php foreach($_GET as $key => $val): if($key != 'acc_tp' && $key != 'user_number'): ?>
                        <input type="hidden" name="<?= $key ?>" value="<?= $val ?>">
                    <?php endif; endforeach; ?>

                    <?php if($g_type == 'bkash'): ?>
                    <div class="bk-wrap">
                        <div class="bk-header"><img src="<?= $gateway_logo ?>" alt="bKash"></div>
                        <div class="bk-merchant">
                            <div class="bk-m-left">
                                <img src="<?= BASE_SITE . $all_info['brand_logo'] ?>" alt="">
                                <div>
                                    <h3><?= $all_info['brand_name'] ?></h3>
                                    <p>Inv No: <?= substr($all_info['transaction_id'], 0, 15) ?>...</p>
                                </div>
                            </div>
                            <div class="bk-m-right">৳<?= number_format($all_info['total_amount'], 2) ?></div>
                        </div>
                        <div class="bk-body">
                            <div class="bk-label">Your bKash Account Number</div>
                            <input type="tel" name="user_number" id="real_user_number" class="bk-input" placeholder="e.g 01XXXXXXXXX" maxlength="11" autocomplete="off" onkeyup="checkInput()">
                            <p class="bk-terms">Confirm and proceed, <a href="#">terms & conditions</a></p>
                        </div>
                        <div class="bk-footer">
                            <div class="bk-btns">
                                <button type="button" class="bk-btn bk-btn-cancel" onclick="window.history.back();">Cancel</button>
                                <button type="submit" class="bk-btn bk-btn-confirm" id="real_confirm_btn">Confirm</button>
                            </div>
                            <div class="bk-helpline">
                                <svg width="14" viewBox="0 0 24 24" fill="currentColor"><path d="M6.62 10.79c1.44 2.83 3.76 5.14 6.59 6.59l2.2-2.2c.27-.27.67-.36 1.02-.24 1.12.37 2.33.57 3.57.57.55 0 1 .45 1 1V20c0 .55-.45 1-1 1-9.39 0-17-7.61-17-17 0-.55.45-1 1-1h3.5c.55 0 1 .45 1 1 0 1.25.2 2.45.57 3.57.11.35.03.74-.25 1.02l-2.2 2.2z"/></svg> 
                                16247
                            </div>
                            <div class="bk-copy">© 2026 bKash, All Rights Reserved</div>
                        </div>
                    </div>

                    <?php elseif($g_type == 'nagad'): ?>
                    <div class="ng-wrap">
                        <svg class="ng-cart" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="1.5"><path d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 11-4 0 2 2 0 014 0z" stroke-linecap="round" stroke-linejoin="round"/><rect x="8" y="7" width="4" height="4" fill="#fff"/><rect x="13" y="6" width="3" height="5" fill="#fff"/></svg>
                        <div class="ng-title"><?= $all_info['brand_name'] ?></div>
                        
                        <div class="ng-details">
                            Invoice No: <span><?= substr($all_info['transaction_id'], 0, 18) ?>...</span><br>
                            Total Amount: <span>BDT <?= number_format($all_info['total_amount'], 2) ?></span><br>
                            Charge: <span>BDT <?= number_format($all_info['fees_amount'], 2) ?></span>
                        </div>

                        <div class="ng-label">Your Nagad Account Number</div>
                        
                        <div class="digit-group" id="digitGroup">
                            <input type="tel" class="digit-box" maxlength="1" data-index="0"><input type="tel" class="digit-box" maxlength="1" data-index="1"><input type="tel" class="digit-box" maxlength="1" data-index="2">
                            <span class="digit-dash">-</span>
                            <input type="tel" class="digit-box" maxlength="1" data-index="3"><input type="tel" class="digit-box" maxlength="1" data-index="4"><input type="tel" class="digit-box" maxlength="1" data-index="5"><input type="tel" class="digit-box" maxlength="1" data-index="6">
                            <span class="digit-dash">-</span>
                            <input type="tel" class="digit-box" maxlength="1" data-index="7"><input type="tel" class="digit-box" maxlength="1" data-index="8"><input type="tel" class="digit-box" maxlength="1" data-index="9"><input type="tel" class="digit-box" maxlength="1" data-index="10">
                        </div>
                        <input type="hidden" name="user_number" id="real_user_number">

                        <p class="ng-terms">By clicking/tapping "Proceed" you are agreeing<br>to our <a href="#">Terms and Conditions</a></p>

                        <div class="ng-btns">
                            <button type="submit" class="ng-btn" id="real_confirm_btn">Proceed</button>
                            <button type="button" class="ng-btn ng-btn-cancel" onclick="window.history.back();">Close</button>
                        </div>
                        <img src="<?= $gateway_logo ?>" class="ng-logo">
                    </div>

                    <?php else: ?>
                    <div class="ur-wrap">
                        <div class="ur-logo-wrap"><img src="<?= $gateway_logo ?>"></div>
                        
                        <div class="ur-box">
                            <h3><?= $all_info['brand_name'] ?></h3>
                            <p>Invoice Number:<br><b><?= substr($all_info['transaction_id'], 0, 15) ?>...</b><br>Amount: <b>BDT <?= number_format($all_info['total_amount'], 2) ?></b></p>
                        </div>

                        <div class="ur-label">Enter Your <?= $gateway_name ?> Account Number</div>
                        <input type="tel" name="user_number" id="real_user_number" class="ur-input" placeholder="e.g 01XXXXXXXXX" maxlength="11" autocomplete="off" onkeyup="checkInput()">
                        
                        <p class="ur-terms">By clicking on <b>Confirm</b>, you are<br>agreeing to the <a>terms & conditions</a></p>

                        <div class="ur-footer">
                            <div class="ur-btns">
                                <button type="button" class="ur-btn ur-btn-cancel" onclick="window.history.back();">Close</button>
                                <button type="submit" class="ur-btn ur-btn-confirm" id="real_confirm_btn">Confirm</button>
                            </div>
                            <div class="ur-helpline">📞 <?= $helpline ?></div>
                        </div>
                    </div>
                    <?php endif; ?>
                </form>

                <?php else: ?>
                <div class="step2-wrap">
                    <div class="s2-header">
                        <img src="<?= $gateway_logo ?>" alt="Logo">
                    </div>
                    
                    <div class="s2-content">
                        <div class="s2-box">
                            <p>PERSONAL NUMBER</p>
                            <h2><?= get_value($setting['params'], 'personal_number') ?></h2>
                            <button type="button" class="s2-copy copy" data-clipboard-text="<?= get_value($setting['params'], 'personal_number') ?>">Copy Number</button>
                        </div>

                        <ul class="s2-list">
                            <li><div class="s2-circle">১</div> উপরের পার্সোনাল অ্যাকাউন্ট নম্বরটি কপি করুন।</li>
                            <li><div class="s2-circle">২</div> আপনার <?= $gateway_name ?> অ্যাপ থেকে 'সেন্ড মানি' (Send Money) অপশনে যান।</li>
                            
                            <div class="s2-img-wrap">
                                <img src="<?= base_url('public/assets/img/steps/' . $g_type . '.png') ?>" 
                                     alt="Send Money Steps" 
                                     onerror="this.src='https://placehold.co/260x120/e2e8f0/475569?text=Upload+<?= $gateway_name ?>+Screenshot'">
                            </div>

                            <li><div class="s2-circle">৩</div> একাউন্ট নম্বর পেস্ট করে ঠিক <b><?= number_format($all_info['total_amount'], 2) ?></b> টাকা সেন্ড মানি করুন।</li>
                        </ul>

                        <div class="s2-timer-box">
                            <div class="s2-pulse"><div class="s2-dot"></div> <span id="pollingText">Checking Payment...</span></div>
                            <div class="s2-time" id="countdownTimer">03:00</div>
                            <button type="button" id="tryAgainBtn" onclick="manualCheck()" style="display:none; margin: 10px auto 0 auto; background:<?= $theme_color ?>; color:#fff; border:none; padding:8px 15px; border-radius:4px; font-weight:bold; cursor:pointer;">Try Again</button>
                        </div>
                    </div>
                </div>
                <?php endif; ?>

            </div>
        </div>

        <script>
            const confirmBtn = document.getElementById('real_confirm_btn');
            const hiddenInput = document.getElementById('real_user_number');
            
            // ==========================================
            // Validation For Single Input (bKash, Upay, Rocket)
            // ==========================================
            function checkInput() {
                if(!hiddenInput) return;
                let val = hiddenInput.value.replace(/[^0-9]/g, '');
                hiddenInput.value = val;
                
                if(val.length === 11 && val.startsWith('01')) {
                    confirmBtn.disabled = false;
                    confirmBtn.classList.add('active');
                } else {
                    confirmBtn.disabled = true;
                    confirmBtn.classList.remove('active');
                }
            }

            // ==========================================
            // Validation For 11-Digit Box with Dashes (Nagad)
            // ==========================================
            const inputs = document.querySelectorAll('.digit-box');
            if(inputs.length > 0) {
                setTimeout(() => inputs[0].focus(), 300);

                inputs.forEach((input, index) => {
                    input.addEventListener('input', (e) => {
                        e.target.value = e.target.value.replace(/[^0-9]/g, '');
                        if (e.target.value.length === 1 && index < 10) inputs[index + 1].focus();
                        checkAllBoxes();
                    });

                    input.addEventListener('keydown', (e) => {
                        if (e.key === 'Backspace' && e.target.value === '' && index > 0) inputs[index - 1].focus();
                    });

                    input.addEventListener('paste', (e) => {
                        e.preventDefault();
                        let pasteData = (e.clipboardData || window.clipboardData).getData('text').replace(/\D/g, '').substring(0, 11);
                        if(pasteData) {
                            let chars = pasteData.split('');
                            chars.forEach((char, i) => { if(inputs[i]) inputs[i].value = char; });
                            let focusIndex = chars.length < 11 ? chars.length : 10;
                            inputs[focusIndex].focus();
                            checkAllBoxes();
                        }
                    });
                });

                function checkAllBoxes() {
                    let val = Array.from(inputs).map(i => i.value).join('');
                    hiddenInput.value = val;
                    if(val.length === 11 && val.startsWith('01')) {
                        confirmBtn.disabled = false;
                        confirmBtn.classList.add('active');
                    } else {
                        confirmBtn.disabled = true;
                        confirmBtn.classList.remove('active');
                    }
                }
            }

            // ==========================================
            // Timer and Polling Logic (Step 2)
            // ==========================================
            <?php if (!empty($user_send_number)): ?>
            let timeLeft = 3 * 60; // 3 Minutes
            let timerId;
            let pollingId;
            const tmpId = "<?= $all_info['tmp_ids'] ?>";
            const userNumber = "<?= $user_send_number ?>";
            const exactAmount = "<?= $all_info['total_amount'] ?>";
            const gatewayMethod = "<?= $g_type ?>";

            function updateTimer() {
                let minutes = Math.floor(timeLeft / 60);
                let seconds = timeLeft % 60;
                document.getElementById('countdownTimer').innerText = `${minutes.toString().padStart(2, '0')}:${seconds.toString().padStart(2, '0')}`;
                
                if (timeLeft <= 0) {
                    clearInterval(timerId);
                    clearInterval(pollingId);
                    document.getElementById('pollingText').innerText = "Time expired!";
                    document.querySelector('.s2-dot').style.display = 'none';
                    document.getElementById('tryAgainBtn').style.display = 'none';
                    setTimeout(() => { window.history.back(); }, 2000); 
                }
                timeLeft--;
            }

            function checkPayment() {
                const apiUrl = `<?= base_url('api/check_live_payment') ?>?tmp_id=${tmpId}&user_number=${userNumber}&amount=${exactAmount}&method=${gatewayMethod}`;
                fetch(apiUrl)
                    .then(response => response.json())
                    .then(data => {
                        if (data.status === 'success') {
                            clearInterval(timerId);
                            clearInterval(pollingId);
                            document.getElementById('pollingText').innerText = "Payment Successful!";
                            document.querySelector('.s2-dot').style.background = '#10b981';
                            document.querySelector('.s2-dot').style.animation = 'none';
                            document.getElementById('tryAgainBtn').style.display = 'none';
                            setTimeout(() => { window.location.href = data.redirect_url; }, 1500);
                        }
                    }).catch(error => console.error('Error:', error));
            }

            function manualCheck() {
                const btn = document.getElementById('tryAgainBtn');
                let oldText = btn.innerText;
                btn.innerText = "Checking...";
                btn.style.opacity = '0.7';
                btn.disabled = true;
                
                checkPayment();
                setTimeout(() => { btn.innerText = oldText; btn.style.opacity = '1'; btn.disabled = false; }, 3000);
            }

            timerId = setInterval(updateTimer, 1000);
            pollingId = setInterval(checkPayment, 10000);

            setTimeout(() => {
                let btn = document.getElementById('tryAgainBtn');
                if(btn) btn.style.display = 'block';
            }, 15000);
            <?php endif; ?>

            $(document).on("click", ".copy", function() {
                let vl = $(this).attr('data-clipboard-text'), params = { 'type': 'text', 'value': vl };
                copyToClipBoard(params, 'toast')
            });
        </script>

    <?php else: 
    // =======================================================
    // ORIGINAL WRAPPER (Agent, Merchant, Normal Transfer)
    // =======================================================
    ?>
    <div class="up-container max-w-md overflow-hidden mx-auto p-8 relative sm:bg-white sm:rounded-lg sm:shadow-lg sm:shadow-[#0057d0]/10 sm:min-w-[650px] sm:flex sm:flex-wrap">
        <div class="w-full h-12 shadow-md shadow-[#0057d0]/5 rounded-lg overflow-hidden flex justify-between items-center p-5 bg-white sm:bg-[#fbfcff]  sm:shadow-none sm:ring-1 sm:ring-[#0057d0]/10">
            <div class>
                <a href="<?= BASE_SITE; ?>">
                    <svg width="16" viewBox="0 0 17 19" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <path d="M6 18V10H11V18" stroke="#94A9C7" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"></path>
                        <path d="M1 6.95L8.5 1L16 6.95V16.3C16 16.7509 15.8244 17.1833 15.5118 17.5021C15.1993 17.8209 14.7754 18 14.3333 18H2.66667C2.22464 18 1.80072 17.8209 1.48816 17.5021C1.17559 17.1833 1 16.7509 1 16.3V6.95Z" stroke="#6D7F9A" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"></path>
                    </svg>
                </a>
            </div>
            <button type="button" onclick="window.history.back();">
                <svg width="19" viewBox="0 0 19 19" fill="none" xmlns="http://www.w3.org/2000/svg">
                    <path d="M9.5 1C4.80558 1 1 4.80558 1 9.5C1 14.1944 4.80558 18 9.5 18C14.1944 18 18 14.1944 18 9.5C18 4.80558 14.1944 1 9.5 1Z" stroke="#6D7F9A" stroke-width="1.5"></path>
                    <path d="M10.7749 12.9L7.3749 9.50002L10.7749 6.10002" stroke="#94A9C7" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"></path>
                </svg>
            </button>
        </div>

        <div class="w-full mb-8">
            <div class="flex flex-col sm:flex-row flex-wrap mt-5 sm:justify-between sm:items-center">
                <div class="bg-white shadow shadow-[#0057d0]/5 rounded-lg px-5 py-3 sm:h-[85px] flex items-center sm:w-[70%] sm:shadow-none sm:ring-1 sm:ring-[#0057d0]/10">
                    <div class="w-[55px] h-[55px] p-1.5 flex justify-center items-center mr-4 ring-1 ring-[#0057d0]/10 rounded-full">
                        <img src="<?= BASE_SITE . $all_info['brand_logo'] ?>" alt="<?= $all_info['brand_name']  ?>" class="w-[80%]">
                    </div>
                    <div class="flex flex-col">
                        <h3 class="font-semibold text-[#6D7F9A] text-sm"><?= $all_info['brand_name'] ?></h3>
                        <span class="text-[#94a9c7] text-xs">Invoice ID :<span class="text-[#6D7F9A] text-xs"> <?= $all_info['transaction_id'] ?></span></span>
                    </div>
                </div>
                <div class="shadow shadow-[#0057d0]/5 rounded-lg py-3 px-2 sm:h-[85px] flex flex-col sm:items-center sm:justify-center sm:shadow-none sm:ring-1 sm:ring-[#0057d0]/10 mt-3 sm:w-[25%] sm:mt-0">
                    <div class="w-full h-20 mb-4 sm:mt-0 flex justify-center items-center">
                        <img src="<?= BASE_SITE . payment_option($setting['g_type']) ?>" alt="<?= $setting['g_type'] ?>" class="h-[80%]">
                    </div>
                </div>
            </div>

            <div class="method">
                <div class="brand-bg p-5 mt-3 rounded-lg overflow-auto">
                    <div class="text-center transaction mt-3">
                        <h2 class="mb-3 font-semibold text-white font-bangla">ট্রান্সজেকশন আইডি দিন</h2>
                        <input type="text" id="transaction_id" name="transaction_id" placeholder="ট্রান্সজেকশন আইডি দিন" class="font-bangla appearance-none w-full text-[15px] rounded-[10px] sm:bg-[#fbfcff] shadow shadow-[#0057d0]/5 px-5 py-3.5 placeholder-[#94A9C7] focus:outline-none focus:ring-1 focus:ring-[#0057d0]" maxlength="14" autocomplete="off" autofocus>
                    </div>

                    <?php
                    if ($setting['t_type'] == 'bank') {
                        $file = __DIR__ . '/methods/bank.php';
                        include $file;
                    } else {
                        $file = __DIR__ . '/methods/' . $setting['g_type'] . '.php';
                        if (file_exists($file)) { include $file; }
                    }
                    ?>
                </div>
            </div>
        </div>

        <div class="w-full fixed rounded-t-2xl backdrop-blur-sm py-[18px] bottom-0 left-0 sm:static sm:rounded-[10px] sm:px-4 sm:py-3.5 text-center payment_submit_done payment_submit_btn font-semibold text-white cursor-pointer" data-tmp_id="<?= session('tmp_ids') ?>" data-href=" <?= base_url('api/save_payment/' . $setting['g_type'] . '?acc_tp=' . @$_GET['acc_tp']) ?>"> VERIFY </div>
    </div>

    <script>
        var token = '<?= csrf_hash() ?>';
        $('.payment_submit_done').on("click", function(event) {
            event.preventDefault();
            var element = $(this),
                url = element.attr("data-href"),
                tmp_id = element.attr("data-tmp_id"),
                t_type = "<?= $setting['t_type'] ?? '' ?>",
                transaction_id = $('#transaction_id').val(),
                acc_tp = "<?= $_GET['acc_tp'] ?? '' ?>",
                data = $.param({ token: token, tmp_id: tmp_id, transaction_id: transaction_id, t_type: t_type, acc_tp: acc_tp });

            element.prop("disabled", true);
            element.html('<p style="color:blue">🕥 Loading...</p>');
            $("#loader").css("display", "flex");
            setTimeout(function() {
                $.post(url, data, function(_result) {
                    showToast(_result.message, _result.status);
                    if (_result.redirect) {
                        setTimeout(function() { window.location.replace(_result.redirect); }, 1000);
                    }
                }, 'json').always(function() {
                    element.prop("disabled", false);
                    element.html('VERIFY'); 
                    $("#loader").css("display", "none");
                });
            }, 1000);
        });
    </script>
    <?php endif; ?>

</body> 
</html>