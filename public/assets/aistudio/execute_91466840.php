<!doctype html>
<html lang="en">

<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no, viewport-fit=cover" />
    <title>Secure Payment - <?= get_option('site_name', 'Your Site') ?></title>
    <link rel="shortcut icon" type="image/x-icon" href="<?= BASE_SITE . get_option('site_icon', BASE_SITE . "assets/images/favicon.png") ?>">
    
    <?= link_asset('css/stylev2.css') ?>

    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    
    <style>
        /* * ISOLATED CSS (No conflict with your theme) * */
        #sp-wrapper {
            font-family: 'Inter', sans-serif;
            background-color: #f4f7f9 !important;
            min-height: 100vh;
            min-height: 100dvh; 
            display: flex;
            justify-content: center;
            align-items: center;
            margin: 0;
            padding: 15px 15px env(safe-area-inset-bottom, 30px) 15px !important;
            box-sizing: border-box;
        }

        #sp-wrapper * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        /* --- Main Box (Perfect Mobile & PC View) --- */
        #sp-wrapper .sp-box {
            background: #ffffff !important;
            width: 100%;
            max-width: 390px;
            height: 85vh; 
            height: 85dvh;
            max-height: 750px; 
            min-height: 550px;
            border-radius: 20px !important;
            box-shadow: 0 10px 35px rgba(0, 0, 0, 0.08) !important;
            display: flex;
            flex-direction: column;
            overflow: hidden !important;
            position: relative !important;
        }

        /* --- Header Section --- */
        #sp-wrapper .sp-header {
            background: #ffffff !important;
            padding-top: 15px !important;
            flex-shrink: 0;
        }

        #sp-wrapper .sp-topbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 0 15px !important;
        }

        #sp-wrapper .sp-topbar img {
            height: 32px !important;
            border-radius: 6px !important;
            object-fit: contain !important;
        }

        #sp-wrapper .sp-cancel-btn {
            background: #fee2e2 !important;
            color: #ef4444 !important;
            border: none !important;
            width: 32px !important;
            height: 32px !important;
            border-radius: 50% !important;
            font-size: 14px !important;
            display: flex !important;
            justify-content: center !important;
            align-items: center !important;
            cursor: pointer !important;
            transition: all 0.3s ease !important;
        }

        #sp-wrapper .sp-cancel-btn:hover {
            background: #ef4444 !important;
            color: #ffffff !important;
            transform: scale(1.05) !important;
        }

        #sp-wrapper .sp-brand {
            text-align: center !important;
            margin-top: 5px !important;
        }

        #sp-wrapper .sp-brand img {
            height: 55px !important;
            max-width: 120px !important;
            object-fit: contain !important;
            border-radius: 12px !important;
            margin: 0 auto !important;
            display: block !important;
        }

        #sp-wrapper .sp-brand h3 {
            font-size: 16px !important;
            font-weight: 700 !important;
            color: #1e293b !important;
            margin-top: 8px !important;
        }

        /* --- Details & Support Buttons --- */
        #sp-wrapper .sp-header-tabs {
            display: flex;
            justify-content: center;
            gap: 10px !important;
            margin-top: 15px !important;
            padding-bottom: 12px !important;
            border-bottom: 1px solid #f1f5f9 !important;
        }

        #sp-wrapper .sp-htab {
            display: flex !important;
            align-items: center !important;
            gap: 6px !important;
            background: #f8fafc !important;
            color: #475569 !important;
            border: 1px solid #e2e8f0 !important;
            padding: 7px 15px !important;
            border-radius: 30px !important;
            font-size: 12px !important;
            font-weight: 600 !important;
            cursor: pointer !important;
            transition: all 0.2s ease-in-out !important;
        }

        #sp-wrapper .sp-htab svg {
            width: 16px !important;
            height: 16px !important;
            fill: currentColor !important;
        }

        #sp-wrapper .sp-htab.active {
            background: #ff0049 !important;
            color: #ffffff !important;
            border-color: #ff0049 !important;
            box-shadow: 0 4px 10px rgba(255, 0, 73, 0.2) !important;
        }

        /* --- Main Navigation Menu --- */
        #sp-wrapper .sp-menu-wrapper {
            padding: 12px 15px 0 15px !important;
            flex-shrink: 0;
        }

        #sp-wrapper .sp-menu {
            display: flex !important;
            background: #f1f5f9 !important;
            border-radius: 30px !important;
            padding: 4px !important;
            width: 100% !important;
        }

        #sp-wrapper .sp-mbtn {
            flex: 1 !important;
            text-align: center !important;
            font-size: 12px !important;
            font-weight: 600 !important;
            color: #64748b !important;
            padding: 10px 5px !important;
            border-radius: 25px !important;
            cursor: pointer !important;
            transition: 0.3s !important;
            background: transparent !important;
            border: none !important;
        }

        #sp-wrapper .sp-mbtn.active {
            background: #ff0049 !important;
            color: #ffffff !important;
            box-shadow: 0 4px 10px rgba(255, 0, 73, 0.25) !important;
        }

        /* --- Scrollable Content Area --- */
        #sp-wrapper .sp-content {
            flex: 1 !important;
            padding: 15px !important;
            overflow-y: auto !important; 
            scrollbar-width: thin;
        }

        #sp-wrapper .sp-tab-content {
            display: none;
            animation: spFadeIn 0.3s ease !important;
        }

        #sp-wrapper .sp-tab-content.active {
            display: block !important;
        }

        @keyframes spFadeIn {
            from { opacity: 0; transform: translateY(8px); }
            to { opacity: 1; transform: translateY(0); }
        }

        /* --- Payment Grid & Small Cards --- */
        #sp-wrapper .sp-grid {
            display: grid !important;
            grid-template-columns: repeat(2, 1fr) !important;
            gap: 18px 12px !important; 
            padding-top: 10px !important;
        }

        #sp-wrapper .sp-card {
            background: #ffffff !important;
            border: 2px solid #e2e8f0 !important;
            border-radius: 10px !important;
            height: 65px !important; 
            display: flex !important;
            justify-content: center !important;
            align-items: center !important;
            position: relative !important;
            cursor: pointer !important;
            transition: all 0.3s ease !important;
            perspective: 1000px;
        }

        #sp-wrapper .sp-card:hover {
            border-color: #ff0049 !important;
            box-shadow: 0 4px 12px rgba(255, 0, 73, 0.1) !important;
            transform: translateY(-2px) !important;
        }

        #sp-wrapper .sp-card img {
            max-height: 32px !important;
            max-width: 80% !important;
            object-fit: contain !important;
            transition: transform 0.6s ease-in-out;
            transform-style: preserve-3d;
        }

        #sp-wrapper .sp-card.clicked img {
            transform: rotateY(360deg) scale(1.1) !important;
        }

        #sp-wrapper .sp-card.clicked {
            border-color: #ff0049 !important;
            background: #fff0f4 !important;
        }

        #sp-wrapper .sp-ribbon {
            position: absolute !important;
            top: -10px !important;
            right: -5px !important;
            background: #00b894 !important; 
            color: #ffffff !important;
            font-size: 9px !important;
            font-weight: 700 !important;
            padding: 4px 8px !important;
            border-radius: 20px !important;
            box-shadow: 0 2px 6px rgba(0, 184, 148, 0.3) !important;
            text-transform: uppercase !important;
            letter-spacing: 0.5px !important;
            z-index: 5 !important;
            line-height: 1 !important;
        }

        /* --- Support List --- */
        #sp-wrapper .sp-support-list {
            display: flex;
            flex-direction: column;
            gap: 12px;
        }

        #sp-wrapper .sp-support-item {
            display: flex !important;
            align-items: center !important;
            gap: 12px !important;
            padding: 12px 15px !important;
            background: #ffffff !important;
            border: 1px solid #e2e8f0 !important;
            border-radius: 10px !important;
            text-decoration: none !important;
            color: #1e293b !important;
            font-weight: 600 !important;
            font-size: 13px !important;
            transition: 0.2s !important;
        }

        #sp-wrapper .sp-support-item:hover {
            border-color: #cbd5e1 !important;
            background: #f8fafc !important;
        }

        #sp-wrapper .sp-support-item img {
            height: 24px !important;
            width: 24px !important;
        }

        /* --- Transaction Details Box --- */
        #sp-wrapper .sp-details-box {
            background: #ffffff !important;
            border: 1px solid #e2e8f0 !important;
            border-radius: 10px !important;
            padding: 15px !important;
        }

        #sp-wrapper .sp-details-box h4 {
            text-align: center !important;
            font-size: 14px !important;
            font-weight: 600 !important;
            color: #1e293b !important;
            margin-bottom: 12px !important;
            padding-bottom: 12px !important;
            border-bottom: 1px dashed #cbd5e1 !important;
        }

        #sp-wrapper .sp-table {
            width: 100% !important;
            border-collapse: collapse !important;
        }

        #sp-wrapper .sp-table th, 
        #sp-wrapper .sp-table td {
            padding: 8px 0 !important;
            font-size: 13px !important;
            border-bottom: 1px solid #f1f5f9 !important;
        }

        #sp-wrapper .sp-table tr:last-child th, 
        #sp-wrapper .sp-table tr:last-child td {
            border-bottom: none !important;
        }

        #sp-wrapper .sp-table th {
            text-align: left !important;
            color: #64748b !important;
            font-weight: 500 !important;
        }

        #sp-wrapper .sp-table td {
            text-align: right !important;
            color: #0f172a !important;
            font-weight: 700 !important;
        }

        /* --- Sticky Pay Button (Always at Bottom) --- */
        #sp-wrapper .sp-pay-btn {
            flex-shrink: 0 !important;
            width: 100% !important;
            height: 56px !important;
            background: #ff0049 !important;
            color: #ffffff !important;
            border: none !important;
            font-size: 15px !important;
            font-weight: 700 !important;
            text-transform: uppercase !important;
            letter-spacing: 1px !important;
            cursor: pointer !important;
            transition: background 0.3s !important;
            border-radius: 0 0 20px 20px !important;
        }

        #sp-wrapper .sp-pay-btn:hover {
            background: #e60042 !important;
        }

        /* --- Cancel Modal --- */
        .sp-modal-overlay {
            position: fixed !important;
            top: 0 !important;
            left: 0 !important;
            width: 100% !important;
            height: 100% !important;
            background: rgba(15, 23, 42, 0.7) !important;
            backdrop-filter: blur(4px) !important;
            display: flex !important;
            justify-content: center !important;
            align-items: center !important;
            z-index: 999999 !important;
            opacity: 0;
            visibility: hidden;
            transition: 0.3s ease;
        }

        .sp-modal-overlay.show {
            opacity: 1;
            visibility: visible;
        }

        .sp-modal {
            background: #ffffff !important;
            width: 90% !important;
            max-width: 320px !important;
            border-radius: 16px !important;
            padding: 25px 20px !important;
            text-align: center !important;
            transform: scale(0.9);
            transition: 0.3s ease;
        }

        .sp-modal-overlay.show .sp-modal {
            transform: scale(1);
        }

        .sp-modal-icon {
            width: 50px !important;
            height: 50px !important;
            background: #fee2e2 !important;
            border-radius: 50% !important;
            display: flex !important;
            justify-content: center !important;
            align-items: center !important;
            margin: 0 auto 12px auto !important;
        }

        .sp-modal-icon svg {
            width: 24px !important;
            height: 24px !important;
            fill: #ef4444 !important;
        }

        .sp-modal h3 {
            font-family: 'Inter', sans-serif !important;
            font-size: 18px !important;
            font-weight: 700 !important;
            color: #1e293b !important;
            margin-bottom: 8px !important;
        }

        .sp-modal p {
            font-family: 'Inter', sans-serif !important;
            font-size: 13px !important;
            color: #64748b !important;
            margin-bottom: 20px !important;
            line-height: 1.5 !important;
        }

        .sp-modal-actions {
            display: flex !important;
            gap: 10px !important;
        }

        .sp-btn-modal {
            flex: 1 !important;
            padding: 10px !important;
            border-radius: 8px !important;
            font-weight: 600 !important;
            font-size: 13px !important;
            cursor: pointer !important;
            border: none !important;
            transition: 0.2s !important;
        }

        .sp-btn-keep {
            background: #f1f5f9 !important;
            color: #475569 !important;
        }

        .sp-btn-cancel-pay {
            background: #ef4444 !important;
            color: #ffffff !important;
        }

        /* --- Redirecting Overlay --- */
        .sp-redirect-overlay {
            position: absolute !important;
            top: 0; left: 0; width: 100%; height: 100%;
            background: rgba(255, 255, 255, 0.95) !important;
            backdrop-filter: blur(4px) !important;
            display: flex !important;
            flex-direction: column !important;
            justify-content: center !important;
            align-items: center !important;
            z-index: 9999 !important;
            opacity: 0;
            visibility: hidden;
            transition: all 0.4s ease-in-out !important;
            border-radius: 20px !important;
        }

        .sp-redirect-overlay.active {
            opacity: 1;
            visibility: visible;
        }

        .sp-spinner {
            width: 45px !important;
            height: 45px !important;
            border: 4px solid #f1f5f9 !important;
            border-top: 4px solid #ff0049 !important;
            border-radius: 50% !important;
            animation: sp-spin 1s linear infinite !important;
            margin-bottom: 15px !important;
        }

        @keyframes sp-spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }

        .sp-redirect-text {
            font-family: 'Inter', sans-serif !important;
            font-size: 15px !important;
            font-weight: 600 !important;
            color: #1e293b !important;
            text-align: center !important;
            animation: sp-pulse 1.5s infinite ease-in-out !important;
        }

        @keyframes sp-pulse {
            0%, 100% { opacity: 1; }
            50% { opacity: 0.5; }
        }

        /* New: Button to cancel redirect */
        .sp-cancel-redirect-btn {
            margin-top: 25px !important;
            padding: 8px 25px !important;
            background: #ffffff !important;
            color: #64748b !important;
            border: 1px solid #cbd5e1 !important;
            border-radius: 30px !important;
            font-size: 13px !important;
            font-weight: 600 !important;
            cursor: pointer !important;
            transition: all 0.3s ease !important;
        }

        .sp-cancel-redirect-btn:hover {
            background: #fee2e2 !important;
            color: #ef4444 !important;
            border-color: #fca5a5 !important;
        }
    </style>
</head>

<body>
    <div id="sp-wrapper">
        <div class="sp-box">
            
            <div class="sp-redirect-overlay" id="redirectOverlay">
                <div class="sp-spinner"></div>
                <div class="sp-redirect-text">Redirecting to payment page...</div>
                <button class="sp-cancel-redirect-btn" id="btnCancelRedirect">&#x2716; Cancel</button>
            </div>

            <div class="sp-header">
                <div class="sp-topbar">
                    <img src="<?= BASE_SITE . $all_info['brand_logo'] ?>" alt="Small Logo" />
                    <button class="sp-cancel-btn" id="openCancelModal" data-url="<?= base_url('api/checkout/undetected/' . $all_info['tmp_ids'] . '/' . encodeParams('0')) ?>">&#x2716;</button>
                </div>
                
                <div class="sp-brand">
                    <img src="<?= BASE_SITE . $all_info['brand_logo'] ?>" alt="Main Logo" />
                    <h3><?= $all_info['brand_name'] ?></h3>
                </div>
                
                <div class="sp-header-tabs">
                    <div class="sp-htab" data-target="sp-brand-support">
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24">
                            <path d="M12 2C6.486 2 2 6.486 2 12v4.143C2 17.167 2.897 18 4 18h1a1 1 0 0 0 1-1v-5.143a1 1 0 0 0-1-1h-.908C4.648 6.987 7.978 4 12 4s7.352 2.987 7.908 6.857H19a1 1 0 0 0-1 1V18c0 1.103-.897 2-2 2h-2v-1h-4v3h6c2.206 0 4-1.794 4-4 1.103 0 2-.833 2-1.857V12c0-5.514-4.486-10-10-10z"></path>
                        </svg>
                        <span>Support</span>
                    </div>
                    <div class="sp-htab" data-target="sp-brand-details">
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24">
                            <path d="M12 6a3.939 3.939 0 0 0-3.934 3.934h2C10.066 8.867 10.934 8 12 8s1.934.867 1.934 1.934c0 .598-.481 1.032-1.216 1.626a9.208 9.208 0 0 0-.691.599c-.998.997-1.027 2.056-1.027 2.174V15h2l-.001-.633c.001-.016.033-.386.441-.793.15-.15.339-.3.535-.458.779-.631 1.958-1.584 1.958-3.182A3.937 3.937 0 0 0 12 6zm-1 10h2v2h-2z"></path>
                            <path d="M12 2C6.486 2 2 6.486 2 12s4.486 10 10 10 10-4.486 10-10S17.514 2 12 2zm0 18c-4.411 0-8-3.589-8-8s3.589-8 8-8 8 3.589 8 8-3.589 8-8 8z"></path>
                        </svg>
                        <span>Details</span>
                    </div>
                </div>
            </div>

            <div class="sp-menu-wrapper">
                <div class="sp-menu">
                    <?php if (!empty($mobile_s)) { ?>
                        <div class="sp-mbtn" data-target="sp-mobile_banking">Mobile Banking</div>
                    <?php }
                    if (!empty($bank_s)) { ?>
                        <div class="sp-mbtn" data-target="sp-banking_tab">Bank Transfer</div>
                    <?php }
                    if (!empty($int_b_s)) { ?>
                        <div class="sp-mbtn" data-target="sp-international_banking">Others</div>
                    <?php } ?>
                </div>
            </div>

            <div class="sp-content">
                
                <?php if (!empty($mobile_s)) { ?>
                    <div class="sp-tab-content sp-main-tab" id="sp-mobile_banking">
                        <div class="sp-grid">
                            <?php foreach ($mobile_s as $mb) : ?>
                                <div class="sp-card gateway-card" data-url="<?= base_url('api/execute_payment/' . $mb->g_type . '/' . $all_info['tmp_ids'] . '?acc_tp=' . encrypt($mb->active_payment)); ?>">
                                    <img src="<?= BASE_SITE . payment_option($mb->g_type) ?>" alt="<?= $mb->g_type ?>" />
                                    <span class="sp-ribbon"><?= strtoupper($mb->active_payment) ?></span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php } ?>
                
                <?php if (!empty($bank_s)) { ?>
                    <div class="sp-tab-content sp-main-tab" id="sp-banking_tab">
                        <div class="sp-grid">
                            <?php foreach ($bank_s as $mb) : ?>
                                <div class="sp-card gateway-card" data-url="<?= base_url('api/execute_payment/' . $mb->g_type . '/' . $all_info['tmp_ids']); ?>">
                                    <img src="<?= BASE_SITE . payment_option($mb->g_type) ?>" alt="<?= $mb->g_type ?>" />
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php } ?>

                <?php if (!empty($int_b_s)) { ?>
                    <div class="sp-tab-content sp-main-tab" id="sp-international_banking">
                        <div class="sp-grid">
                            <?php foreach ($int_b_s as $mb) : ?>
                                <div class="sp-card gateway-card" data-url="<?= base_url('api/execute_payment/' . $mb->g_type . '/' . $all_info['tmp_ids'] . '?acc_tp=' . encrypt($mb->active_payment)); ?>">
                                    <img src="<?= BASE_SITE . payment_option($mb->g_type) ?>" alt="<?= $mb->g_type ?>" />
                                    <span class="sp-ribbon"><?= strtoupper($mb->active_payment) ?></span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php } ?>

                <div class="sp-tab-content" id="sp-brand-support">
                    <div class="sp-support-list">
                        <?php if (!empty($all_info['whatsapp_number'])) : ?>
                            <a href="https://wa.me/<?= $all_info['whatsapp_number'] ?>" target="_blank" class="sp-support-item">
                                <img src="<?= base_url('public/assets/img/whatsapp.png') ?>" alt="Whatsapp">
                                <span>WhatsApp Support</span>
                            </a>
                        <?php endif; ?>

                        <?php if (!empty($all_info['support_mail'])) : ?>
                            <a href="mailto:<?= $all_info['support_mail'] ?>" class="sp-support-item">
                                <img src="<?= base_url('public/assets/img/email.png') ?>" alt="Email" />
                                <span>Email Support</span>
                            </a>
                        <?php endif; ?>
                        
                        <?php if (!empty($all_info['mobile_number'])) : ?>
                            <a href="tel:<?= $all_info['mobile_number'] ?>" class="sp-support-item">
                                <img src="<?= base_url('public/assets/img/phone-call.png') ?>" alt="Number" />
                                <span>Call Support</span>
                            </a>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="sp-tab-content" id="sp-brand-details">
                    <div class="sp-details-box">
                        <h4>Transaction Details</h4>
                        <table class="sp-table">
                            <tr>
                                <th>Invoice To</th>
                                <td><?= ucfirst($all_info['brand_name']); ?></td>
                            </tr>
                            <tr>
                                <th>Trx ID</th>
                                <td><?= $all_info['transaction_id'] ?></td>
                            </tr>
                            <tr>
                                <th>Amount</th>
                                <td><?= $all_info['amount'] ?></td>
                            </tr>
                            <tr>
                                <th>Charge</th>
                                <td><?= $all_info['fees_amount'] . ' ' . $all_info['fees_type'] ?></td>
                            </tr>
                        </table>
                    </div>
                </div>

            </div>

            <button class="sp-pay-btn">Pay <?= currency_format($all_info['total_amount']) ?></button>
        </div>
    </div>

    <div class="sp-modal-overlay" id="cancelModalOverlay">
        <div class="sp-modal">
            <div class="sp-modal-icon">
                <svg viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                    <path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm4.3 12.9a.996.996 0 0 1-1.41 0L12 13.41l-2.89 2.89a.996.996 0 1 1-1.41-1.41L10.59 12 7.7 9.11A.996.996 0 1 1 9.11 7.7L12 10.59l2.89-2.89a.996.996 0 1 1 1.41 1.41L13.41 12l2.89 2.89c.38.39.38 1.03 0 1.42z"/>
                </svg>
            </div>
            <h3>Cancel Payment?</h3>
            <p>Are you sure you want to cancel this transaction? Your payment will not be processed.</p>
            <div class="sp-modal-actions">
                <button class="sp-btn-modal sp-btn-keep" id="btnKeepPayment">No, Continue</button>
                <button class="sp-btn-modal sp-btn-cancel-pay" id="btnConfirmCancel">Yes, Cancel</button>
            </div>
        </div>
    </div>

    <?= script_asset('js/jquery.js') ?>
    <script>
        $(document).ready(function() {
            // ১. ডিফল্ট ট্যাব চালু করা
            $(".sp-mbtn:first").addClass("active");
            $(".sp-main-tab:first").addClass("active");

            // ২. মেনু ক্লিক ইভেন্ট
            $(".sp-mbtn").click(function() {
                let id = $(this).attr("data-target");
                $(".sp-mbtn, .sp-htab").removeClass("active");
                $(this).addClass("active");
                $(".sp-tab-content").removeClass("active");
                $("#" + id).addClass("active");
            });

            // ৩. হেডার সাপোর্ট/ডিটেইলস ট্যাব ক্লিক ইভেন্ট
            $(".sp-htab").click(function() {
                let id = $(this).attr("data-target");
                $(".sp-mbtn, .sp-htab").removeClass("active");
                $(this).addClass("active");
                $(".sp-tab-content").removeClass("active");
                $("#" + id).addClass("active");
            });

            // ৪. Cancel Modal এর লজিক
            const cancelUrl = $("#openCancelModal").data("url");

            $("#openCancelModal").click(function(e){
                e.preventDefault();
                $("#cancelModalOverlay").addClass("show");
            });

            $("#btnKeepPayment").click(function(){
                $("#cancelModalOverlay").removeClass("show");
            });

            $("#btnConfirmCancel").click(function(){
                if(cancelUrl){
                    window.location.href = cancelUrl;
                }
            });

            $("#cancelModalOverlay").click(function(e){
                if(e.target === this){
                    $(this).removeClass("show");
                }
            });

            // ৫. Gateway Click অ্যানিমেশন এবং রিডাইরেক্ট ক্যানসেল লজিক
            let redirectTimeout;
            let overlayTimeout;

            $(".gateway-card").click(function(e) {
                e.preventDefault(); 
                
                let targetUrl = $(this).attr("data-url");
                let currentCard = $(this);

                if(targetUrl) {
                    $(".gateway-card").removeClass("clicked"); 
                    currentCard.addClass("clicked");

                    // ওভারলে শো করা
                    overlayTimeout = setTimeout(function() {
                        $("#redirectOverlay").addClass("active");
                    }, 400);

                    // রিডাইরেক্ট হওয়ার জন্য ২ সেকেন্ড সময় দিলাম (যাতে ইউজার চাইলে ক্যানসেল করতে পারে)
                    redirectTimeout = setTimeout(function() {
                        window.location.href = targetUrl;
                    }, 2000); 
                }
            });

            // ৬. ভুলে ক্লিক করলে ওভারলে থেকে Cancel করার লজিক
            $("#btnCancelRedirect").click(function() {
                // রিডাইরেক্ট প্রসেস বন্ধ করে দিবে
                clearTimeout(redirectTimeout);
                clearTimeout(overlayTimeout);
                
                // স্ক্রিন স্বাভাবিক করবে
                $("#redirectOverlay").removeClass("active");
                $(".gateway-card").removeClass("clicked");
            });

            // ৭. Back Button Fix (যদি ইউজার পেমেন্ট পেজ থেকে ব্রাউজারের ব্যাক বাটন দিয়ে ফিরে আসে)
            $(window).on('pageshow', function(event) {
                if (event.originalEvent.persisted || performance.getEntriesByType("navigation")[0].type === "back_forward") {
                    $("#redirectOverlay").removeClass("active");
                    $(".gateway-card").removeClass("clicked");
                }
            });
        });
    </script>
</body>
</html>