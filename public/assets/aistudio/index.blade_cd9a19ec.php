<!DOCTYPE html>
<html lang="bn" data-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Deposit &amp; Commission Settings - Telecom Server Pro</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <style>
        :root {
            --sidebar-bg: #111c33;
            --sidebar-hover: #1b2a4a;
            --topbar-bg: #ffffff;
            --body-bg: #f1f5f9;
            --card-bg: #ffffff;
            --text-main: #0f172a;
            --text-muted: #64748b;
            --border-color: #e2e8f0;
            --table-head: #111827;
            --table-head-sub: #1f2937;
            --primary: #2563eb;
            --success: #16a34a;
            --danger: #dc2626;
            --warning: #f59e0b;
            --shadow: 0 2px 12px rgba(15, 23, 42, 0.06);
        }

        [data-theme="dark"] {
            --topbar-bg: #0f172a;
            --body-bg: #0b1120;
            --card-bg: #162033;
            --text-main: #f1f5f9;
            --text-muted: #94a3b8;
            --border-color: #26334d;
            --table-head: #0b1120;
            --table-head-sub: #111c33;
            --shadow: 0 2px 14px rgba(0, 0, 0, 0.35);
        }

        * { box-sizing: border-box; margin: 0; padding: 0; }

        body {
            font-family: 'Segoe UI', system-ui, -apple-system, sans-serif;
            background: var(--body-bg);
            color: var(--text-main);
            font-size: 13px;
            line-height: 1.45;
        }

        /* Topbar */
        .topbar {
            height: 60px;
            background: var(--topbar-bg);
            border-bottom: 1px solid var(--border-color);
            padding: 0 20px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            position: sticky;
            top: 0;
            z-index: 900;
            box-shadow: var(--shadow);
        }

        .topbar-left {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .back-btn {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            background: var(--primary);
            color: #fff;
            text-decoration: none;
            padding: 8px 14px;
            border-radius: 8px;
            font-weight: 600;
            font-size: 12.5px;
        }
        .back-btn:hover { opacity: 0.92; }

        .topbar-right {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .icon-btn {
            width: 36px;
            height: 36px;
            border-radius: 9px;
            border: 1px solid var(--border-color);
            background: var(--body-bg);
            color: var(--text-main);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            font-size: 14px;
        }

        /* Container */
        .container {
            max-width: 1440px;
            margin: 22px auto;
            padding: 0 18px;
        }

        .page-head {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 12px;
            margin-bottom: 16px;
        }

        .page-head h1 {
            font-size: 20px;
            font-weight: 800;
        }

        .page-head p {
            font-size: 12px;
            color: var(--text-muted);
            margin-top: 2px;
        }

        /* Alerts */
        .alert {
            padding: 12px 16px;
            border-radius: 10px;
            margin-bottom: 16px;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .alert-success { background: #dcfce7; color: #166534; border: 1px solid #bbf7d0; }
        .alert-danger { background: #fee2e2; color: #991b1b; border: 1px solid #fecaca; }

        /* Buttons */
        .btn {
            padding: 8px 15px;
            border: none;
            border-radius: 8px;
            font-size: 12.5px;
            font-weight: 600;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            text-decoration: none;
            transition: opacity 0.18s;
        }
        .btn:hover { opacity: 0.9; }
        .btn-primary { background: var(--primary); color: #fff; }
        .btn-success { background: var(--success); color: #fff; }
        .btn-warning { background: var(--warning); color: #111827; }
        .btn-danger { background: var(--danger); color: #fff; }
        .btn-sm { padding: 5px 11px; font-size: 11.5px; border-radius: 6px; }

        /* Main Table Card */
        .card {
            background: var(--card-bg);
            border: 1px solid var(--border-color);
            border-radius: 14px;
            box-shadow: var(--shadow);
            overflow: hidden;
        }

        .table-responsive {
            overflow-x: auto;
            width: 100%;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            min-width: 1220px;
        }

        thead th {
            background: var(--table-head);
            color: #ffffff;
            font-size: 12px;
            font-weight: 700;
            padding: 11px 10px;
            text-align: center;
            border: 1px solid rgba(255,255,255,0.08);
            white-space: nowrap;
        }

        thead tr.sub-head th {
            background: var(--table-head-sub);
            font-size: 11.5px;
            padding: 8px 10px;
        }

        tbody td {
            padding: 12px 10px;
            text-align: center;
            border-bottom: 1px solid var(--border-color);
            border-right: 1px solid var(--border-color);
            vertical-align: middle;
            white-space: nowrap;
        }

        tbody tr:nth-child(even) {
            background: rgba(148, 163, 184, 0.05);
        }

        tbody tr:hover {
            background: rgba(37, 99, 235, 0.05);
        }

        /* Sticky Level Column for Mobile Scroll */
        .sticky-col {
            position: sticky;
            left: 0;
            background: var(--card-bg);
            z-index: 2;
            text-align: left !important;
            font-weight: 700;
            box-shadow: 2px 0 6px rgba(0,0,0,0.04);
        }

        thead .sticky-col {
            background: var(--table-head);
            z-index: 3;
        }

        .text-blue { color: #2563eb; font-weight: 700; }
        .text-red { color: #dc2626; font-weight: 700; }
        .text-green { color: #16a34a; font-weight: 700; }

        .pill {
            display: inline-block;
            padding: 2px 8px;
            border-radius: 12px;
            font-size: 10.5px;
            font-weight: 700;
            margin-top: 3px;
        }
        .pill-on { background: #dcfce7; color: #166534; }
        .pill-off { background: #fee2e2; color: #991b1b; }

        .action-stack {
            display: flex;
            flex-direction: column;
            gap: 5px;
            align-items: center;
        }

        .action-stack .btn {
            width: 70px;
            justify-content: center;
        }

        /* Modal */
        .modal-backdrop {
            display: none;
            position: fixed;
            inset: 0;
            background: rgba(15, 23, 42, 0.6);
            z-index: 2000;
            align-items: center;
            justify-content: center;
            padding: 14px;
            backdrop-filter: blur(2px);
        }
        .modal-backdrop.show { display: flex; }

        .modal-box {
            background: var(--card-bg);
            border-radius: 14px;
            width: 100%;
            max-width: 720px;
            max-height: 92vh;
            display: flex;
            flex-direction: column;
            overflow: hidden;
            box-shadow: 0 24px 50px rgba(0,0,0,0.28);
        }

        .modal-header {
            background: var(--sidebar-bg);
            color: #fff;
            padding: 14px 20px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            font-weight: 700;
            font-size: 15px;
        }

        .modal-close {
            background: none;
            border: none;
            color: #fff;
            font-size: 20px;
            cursor: pointer;
        }

        .modal-body {
            padding: 18px 20px;
            overflow-y: auto;
        }

        .section-label {
            font-size: 11.5px;
            font-weight: 800;
            text-transform: uppercase;
            color: var(--primary);
            margin: 14px 0 8px;
            padding-bottom: 4px;
            border-bottom: 1px solid var(--border-color);
            letter-spacing: 0.4px;
        }
        .section-label:first-child { margin-top: 0; }

        .form-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 12px;
        }

        .form-group {
            display: flex;
            flex-direction: column;
            gap: 4px;
        }

        .form-group label {
            font-size: 11.5px;
            font-weight: 600;
            color: var(--text-muted);
        }

        .form-control {
            padding: 8px 10px;
            border: 1px solid var(--border-color);
            border-radius: 7px;
            background: var(--body-bg);
            color: var(--text-main);
            font-size: 13px;
            outline: none;
        }
        .form-control:focus { border-color: var(--primary); }

        .modal-footer {
            padding: 12px 20px;
            border-top: 1px solid var(--border-color);
            display: flex;
            justify-content: flex-end;
            gap: 10px;
            background: var(--body-bg);
        }

        @media (max-width: 720px) {
            .form-grid { grid-template-columns: 1fr 1fr; }
        }
        @media (max-width: 480px) {
            .form-grid { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>

    <!-- Topbar -->
    <header class="topbar">
        <div class="topbar-left">
            <a href="{{ route('admin.dashboard') }}" class="back-btn">
                <i class="fa-solid fa-arrow-left"></i> Dashboard
            </a>
            <strong>Telecom Server Pro</strong>
        </div>

        <div class="topbar-right">
            <button class="icon-btn" onclick="toggleTheme()" title="Dark / Light Mode">
                <i class="fa-solid fa-moon" id="themeIcon"></i>
            </button>
            <span style="font-weight:700; font-size:12.5px;">
                <i class="fa-solid fa-circle-user" style="color:var(--primary);"></i>
                {{ auth('admin')->user()->username }}
            </span>
        </div>
    </header>

    <div class="container">
        <div class="page-head">
            <div>
                <h1>Deposit &amp; Commission Settings</h1>
                <p>Administration / Reseller Level, Registration Fee &amp; Add Money Commission (%)</p>
            </div>
            <button class="btn btn-primary" onclick="openAddModal()">
                <i class="fa-solid fa-plus"></i> Add New
            </button>
        </div>

        @if(session('success'))
            <div class="alert alert-success">
                <i class="fa-solid fa-circle-check"></i> {{ session('success') }}
            </div>
        @endif

        @if(session('error'))
            <div class="alert alert-danger">
                <i class="fa-solid fa-circle-xmark"></i> {{ session('error') }}
            </div>
        @endif

        @if($errors->any())
            <div class="alert alert-danger">
                <i class="fa-solid fa-triangle-exclamation"></i> {{ $errors->first() }}
            </div>
        @endif

        <div class="card">
            <div class="table-responsive">
                <table>
                    <thead>
                        <tr>
                            <th rowspan="2">ID</th>
                            <th rowspan="2" class="sticky-col">Level</th>
                            <th rowspan="2">Registration</th>
                            <th rowspan="2">Add User</th>
                            <th colspan="3">Main Balance (%)</th>
                            <th colspan="3">Drive Balance (%)</th>
                            <th rowspan="2">Send<br>Money</th>
                            <th rowspan="2">Cash<br>Out</th>
                            <th rowspan="2">Bank</th>
                            <th rowspan="2">Pay<br>Bill</th>
                            <th rowspan="2">Referral</th>
                            <th rowspan="2">Status</th>
                            <th rowspan="2">Action</th>
                        </tr>
                        <tr class="sub-head">
                            <th>bKash</th>
                            <th>Nagad</th>
                            <th>Rocket</th>
                            <th>bKash</th>
                            <th>Nagad</th>
                            <th>Rocket</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($levels as $level)
                            <tr>
                                <td><strong>{{ $level->rank_order }}</strong></td>
                                <td class="sticky-col">
                                    <div>{{ $level->name }}</div>
                                    @if($level->allow_self_registration)
                                        <span class="pill pill-on">Self Reg: ON</span>
                                    @else
                                        <span class="pill pill-off">Self Reg: OFF</span>
                                    @endif
                                </td>
                                <td><strong>{{ number_format($level->registration_fee, 2) }} TK</strong></td>
                                <td>{{ number_format($level->add_user_fee, 2) }} TK</td>

                                <!-- Main Balance Commission -->
                                <td class="text-green">{{ number_format($level->bkash_main_commission, 2) }}%</td>
                                <td class="text-green">{{ number_format($level->nagad_main_commission, 2) }}%</td>
                                <td class="text-green">{{ number_format($level->rocket_main_commission, 2) }}%</td>

                                <!-- Drive Balance Commission -->
                                <td>{{ number_format($level->bkash_drive_commission, 2) }}%</td>
                                <td>{{ number_format($level->nagad_drive_commission, 2) }}%</td>
                                <td>{{ number_format($level->rocket_drive_commission, 2) }}%</td>

                                <!-- Charges & Referral -->
                                <td class="text-blue">{{ number_format($level->send_money_charge, 2) }}<br><small>/1000</small></td>
                                <td class="text-red">{{ number_format($level->cash_out_charge, 2) }}<br><small>/1000</small></td>
                                <td>{{ number_format($level->bank_charge, 2) }}<br><small>TK</small></td>
                                <td>{{ number_format($level->pay_bill_charge, 2) }}<br><small>TK</small></td>
                                <td><strong>{{ number_format($level->referral_bonus, 2) }}</strong></td>

                                <!-- Status Toggle -->
                                <td>
                                    <form method="POST" action="{{ route('admin.reseller-levels.toggle', $level->id) }}">
                                        @csrf
                                        @method('PATCH')
                                        <button type="submit" style="border:none; background:none; cursor:pointer;">
                                            @if($level->status)
                                                <span class="pill pill-on">Active</span>
                                            @else
                                                <span class="pill pill-off">Inactive</span>
                                            @endif
                                        </button>
                                    </form>
                                </td>

                                <!-- Edit / Delete -->
                                <td>
                                    <div class="action-stack">
                                        <button class="btn btn-sm btn-warning"
                                            onclick='openEditModal(@json($level), "{{ route('admin.reseller-levels.update', $level->id) }}")'>
                                            Edit
                                        </button>
                                        <form method="POST" action="{{ route('admin.reseller-levels.destroy', $level->id) }}"
                                              onsubmit="return confirm('আপনি কি {{ $level->name }} লেভেলটি ডিলিট করতে চান?')">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-sm btn-danger">Delete</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="17" style="padding:32px; color:var(--text-muted);">
                                    কোনো লেভেল পাওয়া যায়নি। ওপরে <strong>+ Add New</strong> বাটনে ক্লিক করে যুক্ত করুন।
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Add / Edit Modal -->
    <div class="modal-backdrop" id="levelModal">
        <div class="modal-box">
            <div class="modal-header">
                <span id="modalTitle">Add New Level &amp; Commission</span>
                <button class="modal-close" onclick="closeModal()">&times;</button>
            </div>

            <form id="levelForm" method="POST" action="{{ route('admin.reseller-levels.store') }}">
                @csrf
                <input type="hidden" name="_method" id="formMethod" value="POST">

                <div class="modal-body">
                    <div class="section-label">1. Basic Level &amp; Registration Fees</div>
                    <div class="form-grid">
                        <div class="form-group">
                            <label>Level Name *</label>
                            <input type="text" name="name" id="f_name" class="form-control" placeholder="যেমন: Dealer" required>
                        </div>
                        <div class="form-group">
                            <label>Rank Order (ID) *</label>
                            <input type="number" name="rank_order" id="f_rank" class="form-control" value="1" min="1" required>
                        </div>
                        <div class="form-group">
                            <label>Self Registration *</label>
                            <select name="allow_self_registration" id="f_self_reg" class="form-control">
                                <option value="1">Allowed (চালু)</option>
                                <option value="0">Disabled (বন্ধ)</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Registration Fee (TK) *</label>
                            <input type="number" step="0.01" name="registration_fee" id="f_reg_fee" class="form-control" value="0.00" min="0" required>
                        </div>
                        <div class="form-group">
                            <label>Add User Fee (TK) *</label>
                            <input type="number" step="0.01" name="add_user_fee" id="f_add_user" class="form-control" value="0.00" min="0" required>
                        </div>
                        <div class="form-group">
                            <label>Status *</label>
                            <select name="status" id="f_status" class="form-control">
                                <option value="1">Active</option>
                                <option value="0">Inactive</option>
                            </select>
                        </div>
                    </div>

                    <div class="section-label">2. Main Balance Add Money Commission (%)</div>
                    <div class="form-grid">
                        <div class="form-group">
                            <label>bKash Main (%)</label>
                            <input type="number" step="0.01" name="bkash_main_commission" id="f_bkash_main" class="form-control" value="0.00" min="0" max="100" required>
                        </div>
                        <div class="form-group">
                            <label>Nagad Main (%)</label>
                            <input type="number" step="0.01" name="nagad_main_commission" id="f_nagad_main" class="form-control" value="0.00" min="0" max="100" required>
                        </div>
                        <div class="form-group">
                            <label>Rocket Main (%)</label>
                            <input type="number" step="0.01" name="rocket_main_commission" id="f_rocket_main" class="form-control" value="0.00" min="0" max="100" required>
                        </div>
                    </div>

                    <div class="section-label">3. Drive Balance Add Money Commission (%)</div>
                    <div class="form-grid">
                        <div class="form-group">
                            <label>bKash Drive (%)</label>
                            <input type="number" step="0.01" name="bkash_drive_commission" id="f_bkash_drive" class="form-control" value="0.00" min="0" max="100" required>
                        </div>
                        <div class="form-group">
                            <label>Nagad Drive (%)</label>
                            <input type="number" step="0.01" name="nagad_drive_commission" id="f_nagad_drive" class="form-control" value="0.00" min="0" max="100" required>
                        </div>
                        <div class="form-group">
                            <label>Rocket Drive (%)</label>
                            <input type="number" step="0.01" name="rocket_drive_commission" id="f_rocket_drive" class="form-control" value="0.00" min="0" max="100" required>
                        </div>
                    </div>

                    <div class="section-label">4. Service Charges &amp; Referral Bonus</div>
                    <div class="form-grid">
                        <div class="form-group">
                            <label>Send Money (/1000)</label>
                            <input type="number" step="0.01" name="send_money_charge" id="f_send_money" class="form-control" value="0.00" min="0" required>
                        </div>
                        <div class="form-group">
                            <label>Cash Out (/1000)</label>
                            <input type="number" step="0.01" name="cash_out_charge" id="f_cash_out" class="form-control" value="0.00" min="0" required>
                        </div>
                        <div class="form-group">
                            <label>Bank Charge (TK)</label>
                            <input type="number" step="0.01" name="bank_charge" id="f_bank" class="form-control" value="0.00" min="0" required>
                        </div>
                        <div class="form-group">
                            <label>Pay Bill Charge (TK)</label>
                            <input type="number" step="0.01" name="pay_bill_charge" id="f_pay_bill" class="form-control" value="0.00" min="0" required>
                        </div>
                        <div class="form-group">
                            <label>Referral Bonus (TK)</label>
                            <input type="number" step="0.01" name="referral_bonus" id="f_referral" class="form-control" value="0.00" min="0" required>
                        </div>
                    </div>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-danger" onclick="closeModal()">Cancel</button>
                    <button type="submit" class="btn btn-success"><i class="fa-solid fa-floppy-disk"></i> Save Settings</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        const modal = document.getElementById('levelModal');
        const form = document.getElementById('levelForm');

        function openAddModal() {
            document.getElementById('modalTitle').textContent = 'Add New Level & Commission';
            form.action = "{{ route('admin.reseller-levels.store') }}";
            document.getElementById('formMethod').value = 'POST';

            document.getElementById('f_name').value = '';
            document.getElementById('f_rank').value = '{{ $levels->count() + 1 }}';
            document.getElementById('f_self_reg').value = '1';
            document.getElementById('f_reg_fee').value = '100.00';
            document.getElementById('f_add_user').value = '30.00';
            document.getElementById('f_status').value = '1';
            document.getElementById('f_bkash_main').value = '2.00';
            document.getElementById('f_nagad_main').value = '2.00';
            document.getElementById('f_rocket_main').value = '2.00';
            document.getElementById('f_bkash_drive').value = '0.00';
            document.getElementById('f_nagad_drive').value = '0.00';
            document.getElementById('f_rocket_drive').value = '0.00';
            document.getElementById('f_send_money').value = '15.00';
            document.getElementById('f_cash_out').value = '20.00';
            document.getElementById('f_bank').value = '10.00';
            document.getElementById('f_pay_bill').value = '10.00';
            document.getElementById('f_referral').value = '15.00';

            modal.classList.add('show');
        }

        function openEditModal(level, updateUrl) {
            document.getElementById('modalTitle').textContent = 'Edit — ' + level.name;
            form.action = updateUrl;
            document.getElementById('formMethod').value = 'PUT';

            document.getElementById('f_name').value = level.name;
            document.getElementById('f_rank').value = level.rank_order;
            document.getElementById('f_self_reg').value = level.allow_self_registration ? '1' : '0';
            document.getElementById('f_reg_fee').value = level.registration_fee;
            document.getElementById('f_add_user').value = level.add_user_fee;
            document.getElementById('f_status').value = level.status ? '1' : '0';
            document.getElementById('f_bkash_main').value = level.bkash_main_commission;
            document.getElementById('f_nagad_main').value = level.nagad_main_commission;
            document.getElementById('f_rocket_main').value = level.rocket_main_commission;
            document.getElementById('f_bkash_drive').value = level.bkash_drive_commission;
            document.getElementById('f_nagad_drive').value = level.nagad_drive_commission;
            document.getElementById('f_rocket_drive').value = level.rocket_drive_commission;
            document.getElementById('f_send_money').value = level.send_money_charge;
            document.getElementById('f_cash_out').value = level.cash_out_charge;
            document.getElementById('f_bank').value = level.bank_charge;
            document.getElementById('f_pay_bill').value = level.pay_bill_charge;
            document.getElementById('f_referral').value = level.referral_bonus;

            modal.classList.add('show');
        }

        function closeModal() {
            modal.classList.remove('show');
        }

        function toggleTheme() {
            const html = document.documentElement;
            const icon = document.getElementById('themeIcon');
            const isDark = html.getAttribute('data-theme') === 'dark';
            html.setAttribute('data-theme', isDark ? 'light' : 'dark');
            icon.className = isDark ? 'fa-solid fa-moon' : 'fa-solid fa-sun';
            localStorage.setItem('admin_theme', isDark ? 'light' : 'dark');
        }

        (function () {
            if (localStorage.getItem('admin_theme') === 'dark') {
                document.documentElement.setAttribute('data-theme', 'dark');
                document.getElementById('themeIcon').className = 'fa-solid fa-sun';
            }
        })();
    </script>
</body>
</html>
