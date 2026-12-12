<?php
@ini_set('display_errors', '0');
if (!ob_get_level()) {
    ob_start();
}
require_once __DIR__ . '/../includes/session_fix.php';

header('Content-Type: application/json; charset=utf-8');

function ajax_ok(array $data = []): void {
    while (ob_get_level() > 0) {
        @ob_end_clean();
    }
    if (!headers_sent()) {
        header('Content-Type: application/json; charset=utf-8');
    }
    echo json_encode(array_merge(['ok' => true, 'status' => 'ok'], $data), JSON_UNESCAPED_UNICODE);
    exit;
}

function ajax_error(string $message, int $code = 400): void {
    while (ob_get_level() > 0) {
        @ob_end_clean();
    }
    http_response_code($code);
    if (!headers_sent()) {
        header('Content-Type: application/json; charset=utf-8');
    }
    echo json_encode(['ok' => false, 'status' => 'error', 'error' => $message], JSON_UNESCAPED_UNICODE);
    exit;
}

$action = trim((string)($_GET['action'] ?? $_POST['action'] ?? ''));
if ($action === '') {
    ajax_error('Missing action.', 400);
}

// Fast, zero-DB stylesheet version check for silent background CSS hot-reload
if ($action === 'css_version') {
    if (!isset($_SESSION['user'])) {
        ajax_error('Authentication required.', 401);
    }
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    $themeCssPath = __DIR__ . '/../css/floating_theme.css';
    clearstatcache(true, $themeCssPath);
    $mtime = is_file($themeCssPath) ? (int)@filemtime($themeCssPath) : 0;
    ajax_ok(['version' => $mtime]);
}

require_once __DIR__ . '/../includes/db.php';

try {

    if ($action === 'upcoming_events_notifications') {
        if (!isset($_SESSION['user'])) {
            ajax_error('Authentication required.', 401);
        }
        require_once __DIR__ . '/../includes/timetable_helpers.php';
        $uid = (int)($_SESSION['user'] ?? 0);
        $role = (string)($_SESSION['role'] ?? '');
        $data = timetable_get_upcoming_notifications($conn, $uid, $role, 7);
        $alerts = [];
        $alerts_unread = 0;
        if (in_array($role, ['AcademicFormator', 'Academic Formator'], true)) {
            require_once __DIR__ . '/../includes/academic_module.php';
            $alert_data = afms_get_system_alerts($conn, $uid, 25);
            $alerts = $alert_data['alerts'] ?? [];
            $alerts_unread = (int)($alert_data['unread_count'] ?? 0);
        }
        $data['alerts'] = $alerts;
        $data['alerts_unread'] = $alerts_unread;
        $data['total_unread'] = (int)($data['unread_count'] ?? 0) + $alerts_unread;
        ajax_ok($data);
    }

    if ($action === 'mark_academic_alert_read') {
        if (!isset($_SESSION['user'])) {
            ajax_error('Authentication required.', 401);
        }
        $csrf = (string)($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['csrf_token'] ?? ''));
        if (!verify_csrf_token($csrf)) {
            ajax_error('CSRF token validation failed.', 403);
        }
        $role = (string)($_SESSION['role'] ?? '');
        if (!in_array($role, ['AcademicFormator', 'Academic Formator'], true)) {
            ajax_error('Forbidden.', 403);
        }
        require_once __DIR__ . '/../includes/academic_module.php';
        $uid = (int)($_SESSION['user'] ?? 0);
        $nid = (int)($_POST['notification_id'] ?? 0);
        $marked = afms_mark_system_alerts_read($conn, $uid, $nid);
        if (function_exists('enformasys_invalidate_dashboard_cache')) {
            enformasys_invalidate_dashboard_cache();
        }
        $alert_data = afms_get_system_alerts($conn, $uid, 25);
        ajax_ok([
            'marked' => $marked,
            'alerts' => $alert_data['alerts'] ?? [],
            'alerts_unread' => (int)($alert_data['unread_count'] ?? 0),
        ]);
    }

    if ($action === 'mark_upcoming_events_read') {
        if (!isset($_SESSION['user'])) {
            ajax_error('Authentication required.', 401);
        }
        $csrf = (string)($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['csrf_token'] ?? ''));
        if (!verify_csrf_token($csrf)) {
            ajax_error('CSRF token validation failed.', 403);
        }
        require_once __DIR__ . '/../includes/timetable_helpers.php';
        $uid = (int)($_SESSION['user'] ?? 0);
        $role = (string)($_SESSION['role'] ?? '');

        $raw_ids = $_POST['event_ids'] ?? '';
        $event_ids = is_string($raw_ids) ? json_decode($raw_ids, true) : (is_array($raw_ids) ? $raw_ids : []);
        if (!is_array($event_ids) || count($event_ids) === 0) {
            $cur = timetable_get_upcoming_notifications($conn, $uid, $role, 7);
            $event_ids = array_column($cur['events'] ?? [], 'id');
        }
        $marked = timetable_mark_notifications_read($conn, $uid, $event_ids);
        $alerts_marked = 0;
        if (!empty($_POST['include_alerts']) && in_array($role, ['AcademicFormator', 'Academic Formator'], true)) {
            require_once __DIR__ . '/../includes/academic_module.php';
            $alerts_marked = afms_mark_system_alerts_read($conn, $uid, 0);
        }
        if (function_exists('enformasys_invalidate_dashboard_cache')) {
            enformasys_invalidate_dashboard_cache();
        }
        ajax_ok(['marked' => $marked, 'alerts_marked' => $alerts_marked, 'unread_count' => 0, 'alerts_unread' => 0]);
    }

    if ($action === 'timetable_check_conflict') {
        if (!isset($_SESSION['user'])) {
            ajax_error('Authentication required.', 401);
        }
        require_roles(['Dean', 'Shrine']);
        require_once __DIR__ . '/../includes/timetable_helpers.php';

        $date = trim((string)($_GET['date'] ?? $_POST['date'] ?? ''));
        $start_time = trim((string)($_GET['time'] ?? $_POST['time'] ?? ''));
        $end_time = trim((string)($_GET['end_time'] ?? $_POST['end_time'] ?? ''));
        $exclude_id = (int)($_GET['exclude_id'] ?? $_POST['exclude_id'] ?? 0);
        $location = trim((string)($_GET['location'] ?? $_POST['location'] ?? ''));

        if ($date === '' || $start_time === '' || $end_time === '') {
            ajax_ok(['conflict' => false]);
        }

        $conf = timetable_find_conflict($conn, $date, $start_time, $end_time, $exclude_id, $location);
        if ($conf !== null) {
            http_response_code(409);
            echo json_encode([
                'ok' => false,
                'conflict' => true,
                'invalid_range' => !empty($conf['invalid_range']),
                'error' => (string)$conf['message'],
                'conflicting_event' => $conf,
            ]);
            exit;
        }
        ajax_ok(['conflict' => false]);
    }

    if ($action === 'student_mark_notification_read') {
        require_roles(['Student']);
        if (strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'POST') {
            ajax_error('POST method required.', 405);
        }
        $csrf = (string)($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['csrf_token'] ?? ''));
        if (!verify_csrf_token($csrf)) {
            ajax_error('CSRF token validation failed.', 403);
        }
        $uid = (int)($_SESSION['user'] ?? 0);
        $sid = 0;
        $stmt_sem = $conn->prepare("SELECT id FROM seminarians WHERE user_id = ? LIMIT 1");
        if ($stmt_sem) {
            $stmt_sem->bind_param('i', $uid);
            $stmt_sem->execute();
            if ($row = $stmt_sem->get_result()->fetch_assoc()) {
                $sid = (int)$row['id'];
            }
            $stmt_sem->close();
        }
        if ($sid <= 0) {
            ajax_error('Seminarian record not found.', 404);
        }
        $target = trim((string)($_POST['type'] ?? 'all'));
        $allowed_targets = ['grades', 'my_academic', 'evaluations', 'soa', 'ledger', 'my_balance', 'all'];
        if (!in_array($target, $allowed_targets, true)) {
            ajax_error('Invalid notification type.', 400);
        }
        if ($target === 'grades' || $target === 'my_academic' || $target === 'all') {
            $stmt_upd = $conn->prepare("UPDATE seminarian_access_requests SET is_read = 1 WHERE seminarian_id = ? AND assignment_type = 'Academic' AND status = 'Approved' AND is_read = 0");
            if ($stmt_upd) {
                $stmt_upd->bind_param('i', $sid);
                $stmt_upd->execute();
                $stmt_upd->close();
            }
        }
        if ($target === 'evaluations' || $target === 'all') {
            $stmt_upd = $conn->prepare("UPDATE seminarian_access_requests SET is_read = 1 WHERE seminarian_id = ? AND assignment_type IN ('Spiritual', 'Human', 'Pastoral') AND status = 'Approved' AND is_read = 0");
            if ($stmt_upd) {
                $stmt_upd->bind_param('i', $sid);
                $stmt_upd->execute();
                $stmt_upd->close();
            }
        }
        if ($target === 'soa' || $target === 'ledger' || $target === 'my_balance' || $target === 'all') {
            $stmt_upd = $conn->prepare("UPDATE cashier_soa_requests SET is_read = 1 WHERE seminarian_id = ? AND status IN ('Approved', 'Completed', 'Sent') AND is_read = 0");
            if ($stmt_upd) {
                $stmt_upd->bind_param('i', $sid);
                $stmt_upd->execute();
                $stmt_upd->close();
            }
        }
        ajax_ok(['type' => $target, 'cleared' => true]);
    }

    if ($action === 'cashier_payments_list') {
        require_roles(['Cashier']);
        $current_ay = get_current_academic_year();
        $ay_options = get_active_academic_years();
        if (!in_array($current_ay, $ay_options, true)) {
            array_unshift($ay_options, $current_ay);
        }

        $ay = trim((string)($_GET['academic_year'] ?? $current_ay));
        $sem = trim((string)($_GET['semester'] ?? '1st'));
        if (!in_array($ay, $ay_options, true)) $ay = $current_ay;
        if (!in_array($sem, ['1st', '2nd'], true)) $sem = '1st';

        $payments = [];
        $stmt = $conn->prepare(
            "SELECT p.id, p.payment_date, p.or_number, p.payer_type, p.amount, p.amount_tendered, p.method, p.remaining_balance, p.overpayment,\n"
            . "  COALESCE(up.full_name, u.username) as full_name,\n"
            . "  (\n"
            . "    SELECT GROUP_CONCAT(pi.particular ORDER BY pi.sort_order ASC, pi.id ASC SEPARATOR ', ')\n"
            . "    FROM cashier_payment_items pi\n"
            . "    WHERE pi.payment_id = p.id AND pi.amount > 0.0001\n"
            . "  ) as particulars_summary\n"
            . "FROM lodging_payments p\n"
            . "JOIN seminarians s ON s.id = p.seminarian_id\n"
            . "JOIN users u ON u.id = s.user_id\n"
            . "LEFT JOIN user_profiles up ON up.user_id = u.id\n"
            . "WHERE p.academic_year = ? AND p.semester = ?\n"
            . "ORDER BY p.payment_date DESC, p.id DESC\n"
            . "LIMIT 100"
        );
        $stmt->bind_param('ss', $ay, $sem);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($res && ($r = $res->fetch_assoc())) {
            $payments[] = [
                'id' => (int)($r['id'] ?? 0),
                'payment_date' => (string)($r['payment_date'] ?? ''),
                'or_number' => (string)($r['or_number'] ?? ''),
                'full_name' => (string)($r['full_name'] ?? ''),
                'payer_type' => (string)($r['payer_type'] ?? ''),
                'particulars' => (string)($r['particulars_summary'] ?? ''),
                'amount' => (float)($r['amount'] ?? 0),
                'amount_tendered' => isset($r['amount_tendered']) && $r['amount_tendered'] !== null ? (float)$r['amount_tendered'] : (float)($r['amount'] ?? 0),
                'method' => (string)($r['method'] ?? ''),
                'remaining_balance' => (float)($r['remaining_balance'] ?? 0),
                'change' => (float)($r['overpayment'] ?? 0),
            ];
        }
        ajax_ok(['payments' => $payments]);
    }

    if ($action === 'cashier_record_payment') {
        require_roles(['Cashier']);
        $csrf = (string)($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['csrf_token'] ?? ''));
        if (!verify_csrf_token($csrf)) {
            ajax_error('CSRF token validation failed.', 403);
        }

        require_once __DIR__ . '/../includes/lodging.php';

        $current_ay = get_current_academic_year();
        $ay_options = get_active_academic_years();
        if (!in_array($current_ay, $ay_options, true)) {
            array_unshift($ay_options, $current_ay);
        }

        $payer_types = [
            'Parents',
            'Parish Sponsors',
            'Diocese',
            'Benefactors',
            'Foundations',
            'Individual Sponsors',
            'Other',
        ];
        $methods = [
            'cash' => 'Cash',
            'bank_deposit' => 'Bank Deposit',
            'online_transfer' => 'Online Transfer',
            'check' => 'Check',
            'other' => 'Other',
        ];
        $particular_options = [
            'Boarding Fee',
            'Tuition Fee',
            'Transportation Fee',
            'Computer Fee',
            'Miscellaneous Fee',
            'Other Charges',
            'Previous Balance',
            'Semester Fees',
            'Other',
        ];

        $seminarian_id = (int)($_POST['seminarian_id'] ?? 0);
        $academic_year = trim((string)($_POST['academic_year'] ?? $current_ay));
        $semester = trim((string)($_POST['semester'] ?? '1st'));
        $or_number = trim((string)($_POST['or_number'] ?? ''));
        $payment_date = (string)($_POST['payment_date'] ?? date('Y-m-d'));
        $amount = (float)($_POST['amount'] ?? 0);
        $method = trim((string)($_POST['method'] ?? 'cash'));
        $reference_no = trim((string)($_POST['reference_no'] ?? ''));
        $payer_type = trim((string)($_POST['payer_type'] ?? ''));
        $payer_name = trim((string)($_POST['payer_name'] ?? ''));
        $remarks = trim((string)($_POST['remarks'] ?? ''));

        $selected_amount = (float)($_POST['amount'] ?? 0);
        $tendered_raw = isset($_POST['amount_tendered']) && trim((string)$_POST['amount_tendered']) !== '' ? (float)$_POST['amount_tendered'] : null;

        if ($tendered_raw !== null && $tendered_raw < ($selected_amount - 0.005)) {
            ajax_error('Insufficient cash tendered. Cash received must be at least equal to Amount to Pay.', 400);
        }

        $actual_payment = round($selected_amount, 2);
        if ($tendered_raw !== null) {
            $amount_tendered = round($tendered_raw, 2);
            $change_given = max(0.0, round($amount_tendered - $actual_payment, 2));
        } else {
            $amount_tendered = $actual_payment;
            $change_given = 0.0;
        }
        $amount = $actual_payment;
        $is_partial = false;

        $particulars_select_arr = $_POST['particulars_select'] ?? [];
        $particulars_other_arr = $_POST['particulars_other'] ?? [];
        $particular_amount_arr = $_POST['particular_amount'] ?? [];
        if (!is_array($particulars_select_arr)) $particulars_select_arr = [];
        if (!is_array($particulars_other_arr)) $particulars_other_arr = [];
        if (!is_array($particular_amount_arr)) $particular_amount_arr = [];

        $payment_items = [];
        $max_rows = max(count($particulars_select_arr), count($particular_amount_arr), count($particulars_other_arr));
        for ($i = 0; $i < $max_rows; $i++) {
            $sel = trim((string)($particulars_select_arr[$i] ?? ''));
            $other_txt = trim((string)($particulars_other_arr[$i] ?? ''));
            $amt = (float)($particular_amount_arr[$i] ?? 0);
            if ($sel === '' && $other_txt === '' && !isset($particular_amount_arr[$i])) {
                continue;
            }
            $particular = $sel === 'Other' ? $other_txt : $sel;
            if ($particular === '') {
                continue;
            }
            if ($amt < 0) {
                ajax_error('Particular amount cannot be negative.', 400);
            }
            $payment_items[] = ['particular' => $particular, 'amount' => $amt];
        }

        if ($seminarian_id <= 0) {
            ajax_error('Please select a seminarian.', 400);
        }
        if ($or_number === '') {
            ajax_error('Official Receipt Number is required.', 400);
        }
        if (!in_array($academic_year, $ay_options, true)) {
            ajax_error('Invalid Academic Year.', 400);
        }
        if (!in_array($semester, ['1st', '2nd'], true)) {
            ajax_error('Invalid semester.', 400);
        }
        if ($actual_payment <= 0) {
            ajax_error('Amount must be greater than 0.', 400);
        }
        if (!array_key_exists($method, $methods)) {
            ajax_error('Invalid payment method.', 400);
        }
        if ($payer_type !== '' && !in_array($payer_type, $payer_types, true)) {
            ajax_error('Invalid payer type.', 400);
        }

        $stmt_or = $conn->prepare("SELECT COUNT(*) as c FROM lodging_payments WHERE or_number = ?");
        $stmt_or->bind_param('s', $or_number);
        $stmt_or->execute();
        $exists = (int)($stmt_or->get_result()->fetch_assoc()['c'] ?? 0);
        if ($exists > 0) {
            ajax_error('Official Receipt Number already exists.', 400);
        }

        // Ensure term invoice exists for this seminarian and academic term
        lodging_ensure_student_invoice($conn, $seminarian_id, $academic_year, $semester);

        // Fetch current dynamic balance before this payment
        $bal_info = lodging_get_seminarian_balance($conn, $seminarian_id, $academic_year, $semester);
        $previous_balance = (float)$bal_info['remaining_balance'];
        $total_amount_due = (float)$bal_info['total_due'];
        $total_payments_made = (float)$bal_info['total_paid'];

        // Overpayment Validation: Check if Actual Payment Amount > Current Remaining Balance
        if ($actual_payment > ($previous_balance + 0.005)) {
            $formatted_bal = number_format($previous_balance, 2);
            ajax_error("Payment amount exceeds the current remaining balance. Please enter an amount equal to or less than ₱{$formatted_bal}.", 400);
        }

        $conn->begin_transaction();
        try {
            $received_by = (int)($_SESSION['user'] ?? 0);

            // Resolve exact itemized particulars & amounts from selected items / unpaid FIFO fees
            $distributed_payment_items = cashier_allocate_payment_particulars(
                $conn,
                $seminarian_id,
                $academic_year,
                $semester,
                $actual_payment,
                $payment_items
            );

            $notes_summary = [];
            foreach ($distributed_payment_items as $it) {
                $clean_part = trim((string)preg_replace('/\s*\([^)]*\)/', '', (string)($it['particular'] ?? '')));
                if ($it['amount'] > 0.0001 && $clean_part !== '' && !in_array($clean_part, $notes_summary, true)) {
                    $notes_summary[] = $clean_part;
                }
            }
            $notes_value = implode(', ', $notes_summary);

            $stmt = $conn->prepare(
                "INSERT INTO lodging_payments (or_number, payer_type, payer_name, remarks, seminarian_id, payment_date, academic_year, semester, amount, amount_tendered, method, reference_no, notes, received_by)\n"
                . "VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
            );
            $payer_type_db = $payer_type !== '' ? $payer_type : null;
            $payer_name_db = $payer_name !== '' ? $payer_name : null;
            $remarks_db = $remarks !== '' ? $remarks : null;
            $reference_db = $reference_no !== '' ? $reference_no : null;
            $notes_db = $notes_value !== '' ? $notes_value : null;
            $stmt->bind_param('ssssisssddsssi', $or_number, $payer_type_db, $payer_name_db, $remarks_db, $seminarian_id, $payment_date, $academic_year, $semester, $actual_payment, $amount_tendered, $method, $reference_db, $notes_db, $received_by);
            $stmt->execute();
            $payment_id = (int)$conn->insert_id;

            if ($payment_id > 0) {
                $stmt_item = $conn->prepare("INSERT INTO cashier_payment_items (payment_id, particular, amount, sort_order) VALUES (?, ?, ?, ?)");
                $sort_idx = 0;
                foreach ($distributed_payment_items as $it) {
                    if ($it['amount'] > 0 || stripos($it['particular'], 'rice') !== false) {
                        $p_part = trim((string)preg_replace('/\s*\([^)]*\)/', '', (string)$it['particular']));
                        $p_amt = (float)$it['amount'];
                        $stmt_item->bind_param('isdi', $payment_id, $p_part, $p_amt, $sort_idx);
                        $stmt_item->execute();
                        $sort_idx++;
                    }
                }
                lodging_allocate_payment($conn, $payment_id, $seminarian_id, $actual_payment);
            }

            // Dynamic Balance Computation:
            // Exact Partial Payment Deduction: New Balance = Old Balance - Amount Tendered
            $new_total_payments = round($total_payments_made + $actual_payment, 2);
            $remaining_balance = max(0.0, round($previous_balance - $actual_payment, 2));

            if ($payment_id > 0) {
                $stmt_upd = $conn->prepare("UPDATE lodging_payments SET previous_balance = ?, remaining_balance = ?, overpayment = ? WHERE id = ?");
                $stmt_upd->bind_param('dddi', $previous_balance, $remaining_balance, $change_given, $payment_id);
                $stmt_upd->execute();
            }

            $sync_info = cashier_sync_enrollment_after_payment($conn, $seminarian_id, $academic_year, $semester);

            $conn->commit();
            log_activity((int)($_SESSION['user'] ?? 0), "Recorded payment OR {$or_number} for seminarian ID {$seminarian_id}");
            ajax_ok([
                'payment_id' => $payment_id,
                'receipt_url' => 'cashier_receipt.php?payment_id=' . (int)$payment_id,
                'change' => $change_given,
                'previous_balance' => $previous_balance,
                'remaining_balance' => $remaining_balance,
                'total_amount_due' => $total_amount_due,
                'total_payments_made' => $new_total_payments,
                'term_paid' => $sync_info['term_paid'],
                'upgraded_to_enrolled' => $sync_info['upgraded_to_enrolled'],
                'enrollment_status' => $sync_info['enrollment_status'],
            ]);
        } catch (mysqli_sql_exception $e) {
            $conn->rollback();
            if ($e->getCode() === 1062) {
                ajax_error('Official Receipt Number already exists. Another transaction may have used it simultaneously.', 409);
            }
            ajax_error('Failed to record payment: ' . $e->getMessage(), 500);
        } catch (Exception $e) {
            $conn->rollback();
            ajax_error('Failed to record payment: ' . $e->getMessage(), 500);
        }
    }

    if ($action === 'suggest_or_number') {
        require_roles(['Cashier']);
        $stmt = $conn->query("SELECT or_number FROM lodging_payments ORDER BY id DESC LIMIT 50");
        $max_num = 0;
        $prefix = 'OR-';
        $has_prefix = false;
        $digits_len = 4;
        while ($stmt && ($r = $stmt->fetch_assoc())) {
            $or = trim((string)($r['or_number'] ?? ''));
            if (preg_match('/^([A-Za-z_-]+)?(\d+)$/', $or, $m)) {
                $num = (int)$m[2];
                if ($num > $max_num) {
                    $max_num = $num;
                    if (!empty($m[1])) {
                        $prefix = $m[1];
                        $has_prefix = true;
                    }
                    $digits_len = max(strlen($m[2]), 4);
                }
            }
        }
        $next_num = $max_num + 1;
        $suggested = ($has_prefix ? $prefix : 'OR-') . str_pad((string)$next_num, $digits_len, '0', STR_PAD_LEFT);
        ajax_ok(['suggested' => $suggested]);
    }

    if ($action === 'check_or_number') {
        require_roles(['Cashier']);
        $or = trim((string)($_GET['or_number'] ?? $_POST['or_number'] ?? ''));
        if ($or === '') {
            ajax_ok(['taken' => false, 'or_number' => '']);
        }
        $stmt = $conn->prepare("SELECT COUNT(*) as c FROM lodging_payments WHERE or_number = ?");
        $stmt->bind_param('s', $or);
        $stmt->execute();
        $taken = (int)($stmt->get_result()->fetch_assoc()['c'] ?? 0) > 0;
        ajax_ok(['taken' => $taken, 'or_number' => $or]);
    }

    if ($action === 'get_student_fees') {
        require_roles(['Cashier']);
        $seminarian_id = (int)($_GET['seminarian_id'] ?? $_POST['seminarian_id'] ?? 0);
        $current_ay = get_current_academic_year();
        $ay_options = get_active_academic_years();
        if (!in_array($current_ay, $ay_options, true)) {
            array_unshift($ay_options, $current_ay);
        }
        $academic_year = trim((string)($_GET['academic_year'] ?? $_POST['academic_year'] ?? $current_ay));
        $semester = trim((string)($_GET['semester'] ?? $_POST['semester'] ?? '1st'));

        if ($seminarian_id <= 0) {
            ajax_error('Seminarian ID is required.', 400);
        }

        $stmt_s = $conn->prepare(
            "SELECT s.id, s.program, s.year_level, COALESCE(up.full_name, u.username) as full_name, up.student_id\n"
            . "FROM seminarians s\n"
            . "JOIN users u ON u.id = s.user_id\n"
            . "LEFT JOIN user_profiles up ON up.user_id = u.id\n"
            . "WHERE s.id = ? LIMIT 1"
        );
        $stmt_s->bind_param('i', $seminarian_id);
        $stmt_s->execute();
        $student = $stmt_s->get_result()->fetch_assoc();
        if (!$student) {
            ajax_error('Seminarian not found.', 404);
        }

        require_once __DIR__ . '/../includes/lodging.php';
        $breakdown = lodging_get_student_fee_breakdown($conn, $seminarian_id, $academic_year, $semester);

        ajax_ok([
            'fees' => $breakdown['fees'],
            'previous_balance' => $breakdown['previous_balance'],
            'previous_balance_remaining' => $breakdown['previous_balance_remaining'] ?? $breakdown['previous_balance'],
            'current_term_due' => $breakdown['current_term_due'] ?? 0.0,
            'total_due' => $breakdown['total_due'],
            'total_paid' => $breakdown['total_paid'],
            'remaining_balance' => $breakdown['remaining_balance'] ?? ($breakdown['total_due'] - $breakdown['total_paid']),
            'student' => $student,
        ]);
    }

    if ($action === 'get_academic_access_requests') {
        require_roles(['AcademicFormator', 'Registrar', 'Dean']);
        require_once __DIR__ . '/../includes/access_requests.php';
        $hasTermCols = capstone_access_has_term_columns($conn);
        $termSelect = $hasTermCols ? 'r.academic_year, r.semester, ' : '';
        $requests = [];
        $stmt_par = $conn->query("SELECT r.id, r.seminarian_id, {$termSelect}r.message, r.request_scope, r.requested_subjects, r.requested_at,
                u.username, up.full_name,
                COALESCE(NULLIF(TRIM(stu.student_no),''), NULLIF(TRIM(up.student_id),''), CONCAT('SEM-', LPAD(s.id, 4, '0'))) AS student_no
            FROM seminarian_access_requests r
            JOIN seminarians s ON s.id = r.seminarian_id
            JOIN users u ON u.id = s.user_id
            LEFT JOIN students stu ON stu.user_id = u.id
            LEFT JOIN user_profiles up ON up.user_id = u.id
            WHERE r.assignment_type = 'Academic' AND r.status = 'Pending'
            ORDER BY r.requested_at DESC, r.id DESC");
        if ($stmt_par) {
            while ($row = $stmt_par->fetch_assoc()) {
                $sname = trim((string)($row['full_name'] ?? ''));
                if ($sname === '') {
                    $sname = (string)($row['username'] ?? 'Seminarian');
                }
                $rsubs = [];
                if (!empty($row['requested_subjects'])) {
                    $decoded = json_decode((string)$row['requested_subjects'], true);
                    if (is_array($decoded)) {
                        $rsubs = $decoded;
                    }
                }
                $reqAy = trim((string)($row['academic_year'] ?? ''));
                $reqSem = capstone_access_normalize_semester((string)($row['semester'] ?? ''));
                $termLabel = ($reqAy !== '' && $reqSem !== '')
                    ? ('AY ' . $reqAy . ' · ' . $reqSem . ' Sem')
                    : ($reqAy !== '' ? ('AY ' . $reqAy) : 'Active Term');
                $requests[] = [
                    'id' => (int)($row['id'] ?? 0),
                    'seminarian_id' => (int)($row['seminarian_id'] ?? 0),
                    'academic_year' => $reqAy,
                    'semester' => $reqSem,
                    'term_label' => $termLabel,
                    'display_name' => $sname,
                    'student_no' => (string)($row['student_no'] ?? ''),
                    'message' => (string)($row['message'] ?? ''),
                    'request_scope' => (string)($row['request_scope'] ?? 'whole'),
                    'requested_subjects_list' => $rsubs,
                    'requested_at' => (string)($row['requested_at'] ?? ''),
                    'requested_at_formatted' => !empty($row['requested_at']) ? date('M d, Y - h:i A', strtotime((string)$row['requested_at'])) : '',
                ];
            }
        }
        ajax_ok(['requests' => $requests, 'pending_count' => count($requests)]);
    }

    if ($action === 'cashier_soa_requests_list') {
        require_roles(['Cashier']);
        $status = trim((string)($_GET['status'] ?? 'Pending'));
        $allowed_status = ['Pending', 'Processing', 'Sent', 'Completed'];
        if (!in_array($status, $allowed_status, true)) $status = 'Pending';

        $requests = [];
        $stmt = $conn->prepare(
            "SELECT r.id, r.seminarian_id, r.academic_year, r.semester, r.status, r.requested_at,\n"
            . "  COALESCE(up.full_name, u.username) as full_name\n"
            . "FROM cashier_soa_requests r\n"
            . "JOIN seminarians s ON s.id = r.seminarian_id\n"
            . "JOIN users u ON u.id = s.user_id\n"
            . "LEFT JOIN user_profiles up ON up.user_id = u.id\n"
            . "WHERE r.status = ?\n"
            . "ORDER BY r.requested_at DESC, r.id DESC\n"
            . "LIMIT 200"
        );
        $stmt->bind_param('s', $status);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($res && ($r = $res->fetch_assoc())) {
            $requests[] = [
                'id' => (int)($r['id'] ?? 0),
                'seminarian_id' => (int)($r['seminarian_id'] ?? 0),
                'academic_year' => (string)($r['academic_year'] ?? ''),
                'semester' => (string)($r['semester'] ?? ''),
                'status' => (string)($r['status'] ?? ''),
                'requested_at' => (string)($r['requested_at'] ?? ''),
                'full_name' => (string)($r['full_name'] ?? ''),
            ];
        }
        $counts = ['Pending' => 0, 'Processing' => 0, 'Sent' => 0, 'Completed' => 0];
        $res_c = $conn->query("SELECT status, COUNT(*) as c FROM cashier_soa_requests GROUP BY status");
        while ($res_c && ($rc = $res_c->fetch_assoc())) {
            $st = (string)($rc['status'] ?? '');
            if (isset($counts[$st])) {
                $counts[$st] = (int)$rc['c'];
            }
        }
        ajax_ok(['requests' => $requests, 'counts' => $counts]);
    }

    if ($action === 'cashier_soa_requests_update') {
        require_roles(['Cashier']);
        $csrf = (string)($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['csrf_token'] ?? ''));
        if (!verify_csrf_token($csrf)) {
            ajax_error('CSRF token validation failed.', 403);
        }

        $allowed_status = ['Pending', 'Processing', 'Sent', 'Completed'];
        $req_id = (int)($_POST['request_id'] ?? 0);
        $new_status = trim((string)($_POST['new_status'] ?? ''));
        if ($req_id <= 0 || !in_array($new_status, $allowed_status, true)) {
            ajax_error('Invalid request.', 400);
        }

        $processed_by = (int)($_SESSION['user'] ?? 0);
        $processed_at = in_array($new_status, ['Sent', 'Completed'], true) ? date('Y-m-d H:i:s') : null;
        if ($new_status === 'Sent') {
            $stmt = $conn->prepare("UPDATE cashier_soa_requests SET status = ?, processed_by = ?, processed_at = COALESCE(?, processed_at), is_read = 0 WHERE id = ?");
        } else {
            $stmt = $conn->prepare("UPDATE cashier_soa_requests SET status = ?, processed_by = ?, processed_at = COALESCE(?, processed_at) WHERE id = ?");
        }
        $stmt->bind_param('sisi', $new_status, $processed_by, $processed_at, $req_id);
        $stmt->execute();
        $stmt->close();
        if (function_exists('log_activity')) {
            log_activity($processed_by, "Updated Cashier SOA request #{$req_id} status to {$new_status}", 'cashier_soa_requests', $req_id, 'status', null, $new_status);
        }

        $counts = ['Pending' => 0, 'Processing' => 0, 'Sent' => 0, 'Completed' => 0];
        $res_c = $conn->query("SELECT status, COUNT(*) as c FROM cashier_soa_requests GROUP BY status");
        while ($res_c && ($rc = $res_c->fetch_assoc())) {
            $st = (string)($rc['status'] ?? '');
            if (isset($counts[$st])) {
                $counts[$st] = (int)$rc['c'];
            }
        }
        ajax_ok(['status' => $new_status, 'counts' => $counts]);
    }

    if ($action === 'cashier_accounts_list') {
        require_roles(['Cashier']);
        $current_ay = get_current_academic_year();
        $ay_options = get_active_academic_years();
        if (!in_array($current_ay, $ay_options, true)) {
            array_unshift($ay_options, $current_ay);
        }

        $academic_year = trim((string)($_GET['academic_year'] ?? $current_ay));
        $semester = trim((string)($_GET['semester'] ?? '1st'));
        $year_level = trim((string)($_GET['year_level'] ?? ''));

        if (!in_array($academic_year, $ay_options, true)) $academic_year = $current_ay;
        if (!in_array($semester, ['1st', '2nd'], true)) $semester = '1st';

        $allowed_year_levels = [
            '',
            'Propaedeutic Stage',
            'First Year',
            'Second Year',
            'Third Year',
            'Fourth Year',
            'Completed',
        ];
        if (!in_array($year_level, $allowed_year_levels, true)) $year_level = '';

        $sql = "SELECT s.id as seminarian_id,
                COALESCE(up.full_name, u.username) as full_name,
                up.student_id as student_no,
                s.program, s.year_level, s.formation_status,
                COALESCE(e.enrollment_status, s.enrollment_status) as enrollment_status
            FROM seminarians s
            JOIN users u ON u.id = s.user_id
            LEFT JOIN user_profiles up ON up.user_id = u.id
            LEFT JOIN enrollments e ON e.student_id = s.id AND e.academic_year = ? AND e.semester = ?
            WHERE s.enrollment_status IN ('Enrolled', 'Pending', 'Partially Paid')
              AND (s.year_level <> 'Completed' OR s.year_level IS NULL OR s.year_level = '')";
        $types = 'ss';
        $params = [$academic_year, $semester];
        if ($year_level !== '') {
            $sql .= " AND s.year_level = ?";
            $types .= 's';
            $params[] = $year_level;
        }
        $sql .= " ORDER BY full_name ASC";

        $stmt = $conn->prepare($sql);
        if ($types !== '') {
            $bind = [];
            $bind[] = $types;
            foreach ($params as $k => $v) {
                $bind[] = &$params[$k];
            }
            call_user_func_array([$stmt, 'bind_param'], $bind);
        }
        $stmt->execute();
        $res = $stmt->get_result();

        require_once __DIR__ . '/../includes/lodging.php';
        $rows = [];
        while ($res && ($r = $res->fetch_assoc())) {
            $sid = (int)($r['seminarian_id'] ?? 0);
            $bal_info = lodging_get_seminarian_balance($conn, $sid, $academic_year, $semester);
            $billed = (float)$bal_info['total_due'];
            $paid = (float)$bal_info['total_paid'];
            $bal = round($billed - $paid, 2);
            $rows[] = [
                'seminarian_id' => $sid,
                'full_name' => (string)($r['full_name'] ?? ''),
                'student_no' => (string)($r['student_no'] ?? ''),
                'program' => (string)($r['program'] ?? ''),
                'year_level' => (string)($r['year_level'] ?? ''),
                'formation_status' => (string)($r['formation_status'] ?? ''),
                'enrollment_status' => (string)($r['enrollment_status'] ?? 'Pending'),
                'billed' => $billed,
                'paid' => $paid,
                'balance' => max(0.0, $bal),
                'credit' => $bal < 0 ? abs($bal) : 0.0,
                'previous_balance' => (float)($bal_info['previous_balance'] ?? 0),
                'current_term_due' => (float)($bal_info['current_term_due'] ?? 0),
            ];
        }

        ajax_ok([
            'academic_year' => $academic_year,
            'semester' => $semester,
            'year_level' => $year_level,
            'accounts' => $rows,
        ]);
    }

    if ($action === 'enrollment_enrolled_list') {
        require_roles(['Registrar']);

        $current_ay = get_current_academic_year();
        $ay_options = get_active_academic_years();
        if (!in_array($current_ay, $ay_options, true)) {
            array_unshift($ay_options, $current_ay);
        }

        $allowed_year_levels = [
            'Propaedeutic Stage',
            'First Year',
            'Second Year',
            'Third Year',
            'Fourth Year',
            'Completed',
        ];

        $ay = trim((string)($_GET['academic_year'] ?? ''));
        $yl = trim((string)($_GET['year_level'] ?? ''));
        $page = max(1, (int)($_GET['page'] ?? 1));
        $per_page = 10;
        if ($ay !== '' && !in_array($ay, $ay_options, true)) $ay = '';
        if ($yl !== '' && !in_array($yl, $allowed_year_levels, true)) $yl = '';

        $base_where = " WHERE a.archived_at IS NULL AND a.status = 'Enrolled'";
        $joins = " LEFT JOIN users u ON (a.user_id = u.id OR (a.user_id IS NULL AND a.status = 'Enrolled' AND u.username = a.full_name))"
            . " LEFT JOIN user_profiles p ON p.user_id = u.id"
            . " LEFT JOIN seminarians sem ON sem.user_id = u.id";

        $types = '';
        $params = [];
        if ($ay !== '') {
            $base_where .= " AND a.academic_year = ?";
            $types .= 's';
            $params[] = $ay;
        }
        if ($yl !== '') {
            $base_where .= " AND sem.year_level = ?";
            $types .= 's';
            $params[] = $yl;
        }

        $count_sql = "SELECT COUNT(*) as c FROM applicants a" . $joins . $base_where;
        $stmt_c = $conn->prepare($count_sql);
        if ($types !== '') {
            $bind_c = [];
            $bind_c[] = $types;
            foreach ($params as $k => $v) $bind_c[] = &$params[$k];
            call_user_func_array([$stmt_c, 'bind_param'], $bind_c);
        }
        $stmt_c->execute();
        $total_rows = (int)($stmt_c->get_result()->fetch_assoc()['c'] ?? 0);
        $total_pages = (int)max(1, (int)ceil($total_rows / $per_page));
        if ($page > $total_pages) $page = $total_pages;
        $offset = ($page - 1) * $per_page;

        $sql = "SELECT a.id, a.full_name, a.gender, a.age, a.contact, a.address, a.academic_history, a.parent_info, a.status,\n"
            . "  u.username AS current_username, p.full_name AS profile_full_name, COALESCE(NULLIF(TRIM(p.contact_number), ''), NULLIF(TRIM(p.contact), '')) AS profile_contact, COALESCE(NULLIF(TRIM(p.permanent_address), ''), NULLIF(TRIM(p.address), '')) AS profile_address,\n"
            . "  sem.id AS seminarian_id, sem.year_level AS sem_year_level, sem.is_graduate AS sem_is_graduate\n"
            . "FROM applicants a" . $joins . $base_where . " ORDER BY a.id DESC LIMIT ? OFFSET ?";
        $types_q = $types . 'ii';
        $params_q = $params;
        $params_q[] = $per_page;
        $params_q[] = $offset;

        $stmt = $conn->prepare($sql);
        $bind = [];
        $bind[] = $types_q;
        foreach ($params_q as $k => $v) $bind[] = &$params_q[$k];
        call_user_func_array([$stmt, 'bind_param'], $bind);
        $stmt->execute();
        $res = $stmt->get_result();

        $rows = [];
        while ($res && ($r = $res->fetch_assoc())) {
            $display_name = trim((string)($r['profile_full_name'] ?? ''));
            if ($display_name === '') $display_name = trim((string)($r['current_username'] ?? ''));
            if ($display_name === '') $display_name = (string)($r['full_name'] ?? '');

            $display_contact = trim((string)($r['profile_contact'] ?? ''));
            if ($display_contact === '') $display_contact = (string)($r['contact'] ?? '');

            $display_address = trim((string)($r['profile_address'] ?? ''));
            if ($display_address === '') $display_address = (string)($r['address'] ?? '');

            $is_graduate = ((int)($r['sem_is_graduate'] ?? 0) === 1) || (trim((string)($r['sem_year_level'] ?? '')) === 'Completed');
            $status_text = (string)($r['status'] ?? 'Enrolled');
            $badge_class = 'badge-success';
            if ($is_graduate) {
                $status_text = 'Graduated';
                $badge_class = 'badge-primary';
            }

            $rows[] = [
                'id' => (int)($r['id'] ?? 0),
                'display_name' => $display_name,
                'gender' => (string)($r['gender'] ?? ''),
                'age' => (string)($r['age'] ?? ''),
                'contact' => $display_contact,
                'address' => $display_address,
                'academic_history' => (string)($r['academic_history'] ?? ''),
                'parent_info' => (string)($r['parent_info'] ?? ''),
                'status_text' => $status_text,
                'badge_class' => $badge_class,
                'seminarian_id' => (int)($r['seminarian_id'] ?? 0),
            ];
        }

        ajax_ok([
            'total_rows' => $total_rows,
            'page' => $page,
            'total_pages' => $total_pages,
            'rows' => $rows,
        ]);
    }

    // ── Module 1: Calendar events for the mini-calendar widget ──────────────
    if ($action === 'get_events_for_month') {
        if (!isset($_SESSION['user'])) {
            ajax_error('Not authenticated.', 401);
        }
        $year  = (int)($_GET['year']  ?? date('Y'));
        $month = (int)($_GET['month'] ?? date('n'));
        if ($year < 2000 || $year > 2100) $year = (int)date('Y');
        if ($month < 1   || $month > 12)  $month = (int)date('n');

        $start = sprintf('%04d-%02d-01', $year, $month);
        $end   = date('Y-m-t', strtotime($start));

        $role = (string)($_SESSION['role'] ?? '');
        $show_all = in_array($role, ['Dean', 'Shrine', 'Registrar', 'Rector'], true);

        // Check visibility column exists before using it
        $vis_col_res = $conn->query("SELECT COUNT(*) as c FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'timetable' AND COLUMN_NAME = 'visibility'");
        $has_visibility = $vis_col_res && (int)($vis_col_res->fetch_assoc()['c'] ?? 0) > 0;

        $vis_clause = ($has_visibility && !$show_all) ? " AND visibility = 'all'" : '';

        $stmt = $conn->prepare(
            "SELECT id, event, date, time, type, note"
            . ($has_visibility ? ", end_time, visibility" : "")
            . " FROM timetable"
            . " WHERE date BETWEEN ? AND ?"
            . "   AND archived_at IS NULL"
            . $vis_clause
            . " ORDER BY date ASC, time ASC"
        );
        $stmt->bind_param('ss', $start, $end);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

        $events = [];
        foreach ($rows as $r) {
            $events[] = [
                'id'    => (int)($r['id'] ?? 0),
                'event' => (string)($r['event'] ?? ''),
                'date'  => (string)($r['date'] ?? ''),
                'time'  => (string)($r['time'] ?? ''),
                'type'  => (string)($r['type'] ?? ''),
                'note'  => (string)($r['note'] ?? ''),
                'end_time' => (string)($r['end_time'] ?? ''),
            ];
        }
        ajax_ok(['events' => $events]);
    }

    // ── Module: Student Editable Class Schedule Actions ─────────────────────
    if ($action === 'save_student_schedule') {
        if (!isset($_SESSION['user']) || ($_SESSION['role'] ?? '') !== 'Student') {
            ajax_error('Unauthorized. Student session required.', 403);
        }
        $raw_input = file_get_contents('php://input');
        $json_data = json_decode($raw_input, true);
        if (!is_array($json_data)) $json_data = [];
        $csrf_token = $_POST['csrf_token'] ?? ($json_data['csrf_token'] ?? '');
        if (!verify_csrf_token($csrf_token)) {
            ajax_error('CSRF token validation failed.', 403);
        }
        $user_id = (int)$_SESSION['user'];
        $stmt_s = $conn->prepare("SELECT id FROM seminarians WHERE user_id = ? LIMIT 1");
        $stmt_s->bind_param('i', $user_id);
        $stmt_s->execute();
        $sem = $stmt_s->get_result()->fetch_assoc();
        if (!$sem) {
            ajax_error('Seminarian record not found.', 404);
        }
        $seminarian_id = (int)$sem['id'];

        $schedules = $_POST['schedules'] ?? ($json_data['schedules'] ?? []);
        if (!is_array($schedules)) {
            ajax_error('Invalid schedule data payload.', 400);
        }

        // Ensure student_schedules.teacher column exists (idempotent across Aiven & InfinityFree)
        $has_teacher_col = false;
        $col_res = @$conn->query("SHOW COLUMNS FROM student_schedules LIKE 'teacher'");
        if ($col_res && $col_res->num_rows > 0) {
            $has_teacher_col = true;
        } else {
            if (@$conn->query("ALTER TABLE student_schedules ADD COLUMN teacher VARCHAR(150) NULL DEFAULT NULL AFTER room")) {
                $has_teacher_col = true;
            }
        }

        $saved = [];
        if ($has_teacher_col) {
            $stmt_upsert = $conn->prepare("INSERT INTO student_schedules (seminarian_id, subject_code, subject_name, days, start_time, end_time, room, teacher, updated_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())
                ON DUPLICATE KEY UPDATE 
                    subject_name = VALUES(subject_name),
                    days = VALUES(days),
                    start_time = VALUES(start_time),
                    end_time = VALUES(end_time),
                    room = VALUES(room),
                    teacher = VALUES(teacher),
                    updated_at = NOW()");
        } else {
            $stmt_upsert = $conn->prepare("INSERT INTO student_schedules (seminarian_id, subject_code, subject_name, days, start_time, end_time, room, updated_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, NOW())
                ON DUPLICATE KEY UPDATE 
                    subject_name = VALUES(subject_name),
                    days = VALUES(days),
                    start_time = VALUES(start_time),
                    end_time = VALUES(end_time),
                    room = VALUES(room),
                    updated_at = NOW()");
        }

        foreach ($schedules as $item) {
            $code = trim((string)($item['subject_code'] ?? ''));
            $name = trim((string)($item['subject_name'] ?? ''));
            $days = trim((string)($item['days'] ?? 'MWF'));
            $start = trim((string)($item['start_time'] ?? '08:00 AM'));
            $end = trim((string)($item['end_time'] ?? '09:30 AM'));
            $room = trim((string)($item['room'] ?? 'St. Thomas Hall 201'));
            $teacher_raw = trim((string)($item['teacher'] ?? ''));
            if (strlen($teacher_raw) > 150) {
                $teacher_raw = substr($teacher_raw, 0, 150);
            }
            $teacher_db = ($teacher_raw === '' || strcasecmp($teacher_raw, 'TBA / Faculty') === 0) ? null : $teacher_raw;

            if ($code === '') continue;

            if ($has_teacher_col) {
                $stmt_upsert->bind_param('isssssss', $seminarian_id, $code, $name, $days, $start, $end, $room, $teacher_db);
            } else {
                $stmt_upsert->bind_param('issssss', $seminarian_id, $code, $name, $days, $start, $end, $room);
            }
            $stmt_upsert->execute();

            $saved[] = [
                'code' => $code,
                'subject' => $name,
                'days' => $days,
                'start_time' => $start,
                'end_time' => $end,
                'time' => $start . ' - ' . $end,
                'room' => $room,
                'teacher' => $teacher_db ?? '',
            ];
        }

        ajax_ok([
            'message' => 'Class schedule saved successfully!',
            'schedules' => $saved
        ]);
    }

    if ($action === 'get_student_schedule') {
        if (!isset($_SESSION['user'])) {
            ajax_error('Not authenticated.', 401);
        }
        $user_id = (int)$_SESSION['user'];
        $stmt_s = $conn->prepare("SELECT id FROM seminarians WHERE user_id = ? LIMIT 1");
        $stmt_s->bind_param('i', $user_id);
        $stmt_s->execute();
        $sem = $stmt_s->get_result()->fetch_assoc();
        $seminarian_id = (int)($sem['id'] ?? 0);

        $schedules = [];
        if ($seminarian_id > 0) {
            $has_teacher_col = false;
            $col_res = @$conn->query("SHOW COLUMNS FROM student_schedules LIKE 'teacher'");
            if ($col_res && $col_res->num_rows > 0) {
                $has_teacher_col = true;
            }
            $teacher_sel = $has_teacher_col ? ', teacher' : ', NULL AS teacher';
            $stmt_get = $conn->prepare("SELECT subject_code, subject_name, days, start_time, end_time, room{$teacher_sel}
                FROM student_schedules
                WHERE seminarian_id = ?
                ORDER BY start_time ASC");
            $stmt_get->bind_param('i', $seminarian_id);
            $stmt_get->execute();
            $res = $stmt_get->get_result();
            while ($r = $res->fetch_assoc()) {
                $schedules[] = [
                    'code' => $r['subject_code'],
                    'subject' => $r['subject_name'],
                    'days' => $r['days'],
                    'start_time' => $r['start_time'],
                    'end_time' => $r['end_time'],
                    'time' => $r['start_time'] . ' - ' . $r['end_time'],
                    'room' => $r['room'],
                    'teacher' => (string)($r['teacher'] ?? ''),
                ];
            }
        }
        ajax_ok(['schedules' => $schedules]);
    }

    if ($action === 'toggle_report_access') {
        if (!isset($_SESSION['user'])) {
            ajax_error('Authentication required.', 401);
        }
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            ajax_error('Method not allowed.', 405);
        }
        $csrf = (string)($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['csrf_token'] ?? ''));
        if (!verify_csrf_token($csrf)) {
            ajax_error('CSRF token validation failed.', 403);
        }

        require_once __DIR__ . '/../includes/eval_ui_helpers.php';
        $role = (string)($_SESSION['role'] ?? '');
        $sid = (int)($_POST['seminarian_id'] ?? 0);
        $decision = strtolower(trim((string)($_POST['decision'] ?? '')));
        if ($decision === 'accept') {
            $val = 1;
        } elseif ($decision === 'decline') {
            $val = 0;
        } else {
            $val = (int)($_POST['new_value'] ?? 0);
        }
        $ay = trim((string)($_POST['academic_year'] ?? ''));
        $sem = trim((string)($_POST['semester'] ?? ''));
        $result = eval_handle_report_access_update($conn, $role, $sid, $val, $ay, $sem);
        if (empty($result['ok'])) {
            ajax_error((string)($result['error'] ?? 'Failed to update report access.'), (int)($result['status'] ?? 400));
        }
        ajax_ok($result);
    }

    if ($action === 'term_curriculum_subjects') {
        require_login();
        $role = (string)($_SESSION['role'] ?? '');
        if (!in_array($role, ['Registrar', 'Dean', 'Admin', 'Rector'], true)) {
            ajax_error('Forbidden: insufficient role permissions.', 403);
        }

        $student_id = (int)($_GET['student_id'] ?? 0);
        $academic_year = trim((string)($_GET['academic_year'] ?? get_current_academic_year()));
        $semester = enformasys_normalize_semester((string)($_GET['semester'] ?? '1st'));
        if (!in_array($semester, ['1st', '2nd', 'Summer'], true)) {
            $semester = '1st';
        }
        $raw_yl = trim((string)($_GET['year_level'] ?? ''));
        $year_level = $raw_yl === 'Completed' ? 'Completed' : normalize_year_level($raw_yl);
        if ($year_level === '') {
            $year_level = 'First Year';
        }
        $program = trim((string)($_GET['program'] ?? ''));
        if ($year_level === 'Propaedeutic Stage') {
            $program = 'Propaedeutic';
        } elseif ($program === '' || ($year_level !== 'Completed' && stripos($program, 'Propaedeutic') !== false)) {
            $program = 'Bachelor of Arts in Philosophy';
        }

        $already_enrolled = false;
        $existing_status = '';
        $existing_year_level = '';
        if ($student_id > 0 && $academic_year !== '') {
            $stmt_dup = $conn->prepare(
                "SELECT year_level, enrollment_status FROM enrollments\n"
                . "WHERE student_id = ? AND academic_year = ? AND semester = ?\n"
                . "  AND COALESCE(enrollment_status, '') NOT IN ('Dropped', 'Cancelled')\n"
                . "LIMIT 1"
            );
            if ($stmt_dup) {
                $stmt_dup->bind_param('iss', $student_id, $academic_year, $semester);
                $stmt_dup->execute();
                $dup = $stmt_dup->get_result()->fetch_assoc();
                if ($dup) {
                    $already_enrolled = true;
                    $existing_year_level = (string)($dup['year_level'] ?? '');
                    $existing_status = (string)($dup['enrollment_status'] ?? 'Enrolled');
                }
            }
        }

        $subjects = [];
        $total_units = 0.0;
        if ($year_level !== 'Completed') {
            $curriculum_version_id = 0;
            $stmt_cv = $conn->prepare(
                "SELECT cv.id FROM curriculum_versions cv\n"
                . "LEFT JOIN academic_years ay ON ay.id = cv.academic_year_id\n"
                . "WHERE cv.program = ? AND cv.is_active = 1 AND cv.archived_at IS NULL\n"
                . "ORDER BY (ay.label = ?) DESC, cv.is_current DESC, cv.id DESC LIMIT 1"
            );
            if ($stmt_cv) {
                $stmt_cv->bind_param('ss', $program, $academic_year);
                $stmt_cv->execute();
                $cv_row = $stmt_cv->get_result()->fetch_assoc();
                $curriculum_version_id = (int)($cv_row['id'] ?? 0);
            }

            if ($curriculum_version_id > 0) {
                $stmt_cs = $conn->prepare(
                    "SELECT s.subject_id, s.subject_code, s.subject_name, COALESCE(s.units, 3) AS units\n"
                    . "FROM curriculum_subjects cs\n"
                    . "JOIN subjects s ON s.subject_id = cs.subject_id\n"
                    . "WHERE cs.curriculum_version_id = ? AND cs.year_level = ? AND cs.semester = ?\n"
                    . "  AND cs.is_active = 1 AND s.archived_at IS NULL\n"
                    . "ORDER BY cs.sort_order ASC, s.subject_code ASC"
                );
                if ($stmt_cs) {
                    $stmt_cs->bind_param('iss', $curriculum_version_id, $year_level, $semester);
                    $stmt_cs->execute();
                    $res_cs = $stmt_cs->get_result();
                    while ($row = $res_cs->fetch_assoc()) {
                        $u = (float)($row['units'] ?? 3);
                        $total_units += $u;
                        $subjects[] = [
                            'subject_id' => (int)$row['subject_id'],
                            'subject_code' => (string)$row['subject_code'],
                            'subject_name' => (string)$row['subject_name'],
                            'units' => function_exists('capstone_format_units') ? capstone_format_units($u) : (string)$u,
                        ];
                    }
                }
            }

            if (empty($subjects)) {
                $stmt_fb = $conn->prepare(
                    "SELECT DISTINCT s.subject_id, s.subject_code, s.subject_name, COALESCE(s.units, 3) AS units\n"
                    . "FROM curriculum_subjects cs\n"
                    . "JOIN curriculum_versions cv ON cv.id = cs.curriculum_version_id\n"
                    . "JOIN subjects s ON s.subject_id = cs.subject_id\n"
                    . "WHERE cv.program = ? AND cv.is_active = 1 AND cv.archived_at IS NULL\n"
                    . "  AND cs.year_level = ? AND cs.semester = ? AND cs.is_active = 1 AND s.archived_at IS NULL\n"
                    . "ORDER BY s.subject_code ASC"
                );
                if ($stmt_fb) {
                    $stmt_fb->bind_param('sss', $program, $year_level, $semester);
                    $stmt_fb->execute();
                    $res_fb = $stmt_fb->get_result();
                    while ($row = $res_fb->fetch_assoc()) {
                        $u = (float)($row['units'] ?? 3);
                        $total_units += $u;
                        $subjects[] = [
                            'subject_id' => (int)$row['subject_id'],
                            'subject_code' => (string)$row['subject_code'],
                            'subject_name' => (string)$row['subject_name'],
                            'units' => function_exists('capstone_format_units') ? capstone_format_units($u) : (string)$u,
                        ];
                    }
                }
            }
        }

        ajax_ok([
            'student_id' => $student_id,
            'academic_year' => $academic_year,
            'semester' => $semester,
            'year_level' => $year_level,
            'program' => $program,
            'subjects' => $subjects,
            'subjects_count' => count($subjects),
            'total_units' => function_exists('capstone_format_units') ? capstone_format_units($total_units) : (string)$total_units,
            'already_enrolled' => $already_enrolled,
            'existing_status' => $existing_status,
            'existing_year_level' => $existing_year_level,
        ]);
    }

    if ($action === 'global_search' || $action === 'search') {
        require_login();
        require_once __DIR__ . '/../includes/navigation_helper.php';

        $role = enformasys_normalize_role((string)($_SESSION['role'] ?? ''));
        $uid = (int)($_SESSION['user'] ?? 0);
        $q = trim((string)($_GET['q'] ?? $_POST['q'] ?? ''));
        $qLen = function_exists('mb_strlen') ? mb_strlen($q, 'UTF-8') : strlen($q);
        if ($qLen < 1) {
            ajax_ok(['query' => $q, 'results' => []]);
        }

        $qLower = function_exists('mb_strtolower') ? mb_strtolower($q, 'UTF-8') : strtolower($q);
        $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';

        $returnToRaw = trim((string)($_GET['return_to'] ?? ''));
        $safeReturnTo = enformasys_sanitize_return_to($returnToRaw);
        $withReturn = static function (string $relTarget) use ($safeReturnTo): string {
            $url = capstone_url(ltrim($relTarget, '/'));
            if ($safeReturnTo !== '') {
                $sep = strpos($url, '?') !== false ? '&' : '?';
                $url .= $sep . 'return_to=' . rawurlencode($safeReturnTo);
            }
            return $url;
        };

        $tableExistsCache = [];
        $hasTable = static function (string $table) use ($conn, &$tableExistsCache): bool {
            if (array_key_exists($table, $tableExistsCache)) {
                return $tableExistsCache[$table];
            }
            $exists = false;
            try {
                $stmtT = $conn->prepare("SHOW TABLES LIKE ?");
                if ($stmtT) {
                    $stmtT->bind_param('s', $table);
                    $stmtT->execute();
                    $resT = $stmtT->get_result();
                    $exists = $resT && $resT->num_rows > 0;
                    $stmtT->close();
                }
            } catch (Throwable $e) {
                $exists = false;
            }
            $tableExistsCache[$table] = $exists;
            return $exists;
        };

        $colsCache = [];
        $getCols = static function (string $table) use ($conn, &$colsCache, $hasTable): array {
            if (array_key_exists($table, $colsCache)) {
                return $colsCache[$table];
            }
            $cols = [];
            if (!$hasTable($table)) {
                $colsCache[$table] = $cols;
                return $cols;
            }
            try {
                $safeTbl = str_replace('`', '', $table);
                $resC = $conn->query("SHOW COLUMNS FROM `{$safeTbl}`");
                if ($resC) {
                    while ($rowC = $resC->fetch_assoc()) {
                        if (!empty($rowC['Field'])) {
                            $cols[(string)$rowC['Field']] = true;
                        }
                    }
                }
            } catch (Throwable $e) {
                $cols = [];
            }
            $colsCache[$table] = $cols;
            return $cols;
        };

        $results = [];

        // 1. Role-Scoped Portal Modules & Quick-Action Shortcuts
        $allModuleLinks = [
            ['title' => 'Dashboard', 'subtitle' => 'Portal home & overview', 'path' => 'index.php', 'keywords' => 'home dashboard overview stats summary', 'icon' => 'fa-solid fa-gauge-high'],
            ['title' => 'My Class & Schedule', 'subtitle' => 'Enrolled subjects, rooms & teachers', 'path' => 'modules/my_class.php', 'keywords' => 'my class subjects schedule timetable instructor room teacher', 'icon' => 'fa-solid fa-chalkboard-user'],
            ['title' => 'My Grades', 'subtitle' => 'Academic grades & semester GPA', 'path' => 'modules/student_academic.php', 'keywords' => 'grades prelim midterm final gpa transcript academic standing', 'icon' => 'fa-solid fa-graduation-cap'],
            ['title' => 'Ledger & Statement of Account', 'subtitle' => 'Billing balance, payments & SOA requests', 'path' => 'modules/student_balance.php', 'keywords' => 'ledger balance soa fees payment tuition account', 'icon' => 'fa-solid fa-receipt'],
            ['title' => 'Statement of Account (SOA)', 'subtitle' => 'Official printable Statement of Account', 'path' => 'modules/student_soa.php', 'keywords' => 'soa statement account print billing', 'icon' => 'fa-solid fa-file-invoice'],
            ['title' => 'Academic Evaluation Report', 'subtitle' => 'Academic formation ratings & feedback', 'path' => 'modules/student_academic_evaluation.php', 'keywords' => 'evaluation evaluations report academic formation', 'icon' => 'fa-solid fa-clipboard-check'],
            ['title' => 'Pastoral Evaluation Report', 'subtitle' => 'Pastoral formation ratings & feedback', 'path' => 'modules/student_pastoral_evaluation.php', 'keywords' => 'evaluation evaluations report pastoral formation', 'icon' => 'fa-solid fa-hands-holding-circle'],
            ['title' => 'Spiritual Evaluation Report', 'subtitle' => 'Spiritual formation ratings & feedback', 'path' => 'modules/student_spiritual_evaluation.php', 'keywords' => 'evaluation evaluations report spiritual formation', 'icon' => 'fa-solid fa-hands-praying'],
            ['title' => 'Human Evaluation Report', 'subtitle' => 'Human formation ratings & feedback', 'path' => 'modules/student_human_evaluation.php', 'keywords' => 'evaluation evaluations report human formation', 'icon' => 'fa-solid fa-heart'],
            ['title' => 'Edit My Profile', 'subtitle' => 'Seminarian personal, address & parish details', 'path' => 'modules/student_edit_profile.php', 'keywords' => 'profile address contact parish account edit', 'icon' => 'fa-solid fa-user-pen'],
            ['title' => 'Timetable & Events', 'subtitle' => 'Seminary calendar & upcoming schedule', 'path' => 'modules/timetable.php', 'keywords' => 'timetable calendar events schedule holidays activities', 'icon' => 'fa-solid fa-calendar-days'],
            ['title' => 'Student Profiles Masterfile', 'subtitle' => 'Permanent seminarian records & demographics', 'path' => 'modules/student_profiles.php', 'keywords' => 'students profiles masterfile seminarians directory', 'icon' => 'fa-solid fa-id-card'],
            ['title' => 'Enrollment Records', 'subtitle' => 'Term enrollments, promotion & subject enlistment', 'path' => 'modules/enrollment_records.php', 'keywords' => 'enrollment next year semester promote subjects', 'icon' => 'fa-solid fa-clock-rotate-left'],
            ['title' => 'Manage Seminarians', 'subtitle' => 'Admissions, enrollment & seminarian directory', 'path' => 'modules/applicants.php', 'keywords' => 'applicants admissions seminarians manage profile', 'icon' => 'fa-solid fa-user-gear'],
            ['title' => 'Subject Enrollment', 'subtitle' => 'Manage enrolled subjects per student', 'path' => 'modules/subject_enrollment.php', 'keywords' => 'subject enrollment enlist load courses', 'icon' => 'fa-solid fa-book-bookmark'],
            ['title' => 'Curriculum Master', 'subtitle' => 'Curriculum versions & courses by stage', 'path' => 'modules/curriculum_master.php', 'keywords' => 'curriculum courses subjects prospectus', 'icon' => 'fa-solid fa-book-open'],
            ['title' => 'Academic Years', 'subtitle' => 'Configure active academic years', 'path' => 'modules/academic_years.php', 'keywords' => 'academic year term active semester', 'icon' => 'fa-solid fa-calendar-days'],
            ['title' => 'Formation Summary', 'subtitle' => '4-pillar formation analytics & scores', 'path' => 'modules/formation_summary.php', 'keywords' => 'formation summary analytics pillars evaluations', 'icon' => 'fa-solid fa-layer-group'],
            ['title' => 'Grade Edit Requests', 'subtitle' => 'Approve or review grade edit requests', 'path' => 'modules/grade_edit_requests.php', 'keywords' => 'grade edit requests unlock grades', 'icon' => 'fa-solid fa-file-pen'],
            ['title' => 'Graduate Reports', 'subtitle' => 'Completed & graduated seminarian records', 'path' => 'modules/graduate_reports.php', 'keywords' => 'graduates completed alumni report', 'icon' => 'fa-solid fa-file-signature'],
            ['title' => 'Registrar Analytics', 'subtitle' => 'Enrollment & roster statistics', 'path' => 'modules/registrar_analytics.php', 'keywords' => 'registrar analytics charts stats', 'icon' => 'fa-solid fa-chart-pie'],
            ['title' => 'Admin Analytics', 'subtitle' => 'Institution-wide reports & formation KPIs', 'path' => 'modules/admin_analytics.php', 'keywords' => 'admin analytics overview rector dean', 'icon' => 'fa-solid fa-chart-line'],
            ['title' => 'Academic Dashboard', 'subtitle' => 'Academic Formator workspace', 'path' => 'modules/afms_dashboard.php', 'keywords' => 'afms academic dashboard', 'icon' => 'fa-solid fa-chart-column'],
            ['title' => 'Grade Management', 'subtitle' => 'Encode and review three-term grades', 'path' => 'modules/afms_grades.php', 'keywords' => 'afms grades encoding prelim midterm final', 'icon' => 'fa-solid fa-pen-to-square'],
            ['title' => 'Academic Students', 'subtitle' => 'Student academic standing & records', 'path' => 'modules/afms_students.php', 'keywords' => 'afms students academic records', 'icon' => 'fa-solid fa-users'],
            ['title' => 'Academic Subjects & Teachers', 'subtitle' => 'Subject catalog & instructor assignments', 'path' => 'modules/afms_subjects.php', 'keywords' => 'subjects teachers courses assignments', 'icon' => 'fa-solid fa-book'],
            ['title' => 'Academic Reports', 'subtitle' => 'Individual, standing & performance reports', 'path' => 'modules/afms_reports.php', 'keywords' => 'academic reports performance standing irregular', 'icon' => 'fa-solid fa-file-lines'],
            ['title' => 'Academic Evaluation (AFE)', 'subtitle' => 'Academic formation evaluations', 'path' => 'modules/afe_evaluations.php', 'keywords' => 'afe academic evaluation form', 'icon' => 'fa-solid fa-clipboard-check'],
            ['title' => 'Cashier Dashboard', 'subtitle' => 'Collections & financial workspace', 'path' => 'modules/cashier_dashboard.php', 'keywords' => 'cashier dashboard collections payments ledger', 'icon' => 'fa-solid fa-gauge-high'],
            ['title' => 'Student Accounts', 'subtitle' => 'Seminarian balances & term ledgers', 'path' => 'modules/cashier_accounts.php', 'keywords' => 'cashier student accounts balances ledger', 'icon' => 'fa-solid fa-wallet'],
            ['title' => 'Record Payments', 'subtitle' => 'Post tuition & lodging receipts', 'path' => 'modules/cashier_payments.php', 'keywords' => 'cashier payment receipt billing', 'icon' => 'fa-solid fa-money-bill-wave'],
            ['title' => 'SOA Requests', 'subtitle' => 'Pending & approved Statement of Account requests', 'path' => 'modules/cashier_requests.php', 'keywords' => 'soa requests cashier approve statement', 'icon' => 'fa-solid fa-inbox'],
            ['title' => 'Semester Fees', 'subtitle' => 'Fee schedule & tuition setup', 'path' => 'modules/cashier_fees.php', 'keywords' => 'fees tuition billing setup', 'icon' => 'fa-solid fa-file-invoice-dollar'],
            ['title' => 'Spiritual Formation Evaluations', 'subtitle' => 'Spiritual evaluations & seminarians', 'path' => 'modules/sfe_evaluations.php', 'keywords' => 'spiritual evaluation evaluations sfe', 'icon' => 'fa-solid fa-hands-praying'],
            ['title' => 'Spiritual Reports', 'subtitle' => 'Spiritual formation evaluation reports', 'path' => 'modules/sfe_reports.php', 'keywords' => 'spiritual report reports sfe', 'icon' => 'fa-solid fa-file-lines'],
            ['title' => 'Human Formation Evaluations', 'subtitle' => 'Human evaluations & seminarians', 'path' => 'modules/hfe_evaluations.php', 'keywords' => 'human evaluation evaluations hfe', 'icon' => 'fa-solid fa-heart'],
            ['title' => 'Human Reports', 'subtitle' => 'Human formation evaluation reports', 'path' => 'modules/hfe_reports.php', 'keywords' => 'human report reports hfe', 'icon' => 'fa-solid fa-file-lines'],
            ['title' => 'Pastoral Formation Evaluations', 'subtitle' => 'Pastoral evaluations & seminarians', 'path' => 'modules/pfe_evaluations.php', 'keywords' => 'pastoral evaluation evaluations pfe', 'icon' => 'fa-solid fa-church'],
            ['title' => 'Pastoral Reports', 'subtitle' => 'Pastoral formation evaluation reports', 'path' => 'modules/pfe_reports.php', 'keywords' => 'pastoral report reports pfe', 'icon' => 'fa-solid fa-file-lines'],
        ];

        $moduleMatches = [];
        foreach ($allModuleLinks as $mod) {
            if (!enformasys_can_role_access_return_path($role, $mod['path'])) {
                continue;
            }
            $titleLower = strtolower($mod['title']);
            $haystack = strtolower($mod['title'] . ' ' . $mod['subtitle'] . ' ' . $mod['keywords']);
            if (strpos($haystack, $qLower) !== false) {
                $score = (strpos($titleLower, $qLower) === 0) ? 0 : (strpos($titleLower, $qLower) !== false ? 1 : 2);
                $moduleMatches[] = ['score' => $score, 'mod' => $mod];
            }
        }
        usort($moduleMatches, static function (array $a, array $b): int {
            return $a['score'] <=> $b['score'];
        });
        foreach (array_slice($moduleMatches, 0, 6) as $entry) {
            $mod = $entry['mod'];
            $results[] = [
                'category' => 'Modules',
                'title' => $mod['title'],
                'subtitle' => $mod['subtitle'],
                'url' => $withReturn($mod['path']),
                'icon' => $mod['icon'],
            ];
        }

        // 2. Seminarians / Students (Staff portals only — strictly hidden from Student / Shrine)
        $staffSearchRoles = [
            'Registrar', 'Dean', 'Admin', 'Rector', 'Cashier',
            'AcademicFormator', 'SpiritualDirector', 'HumanFormator', 'PastoralFormator',
        ];
        if (in_array($role, $staffSearchRoles, true) && ($hasTable('seminarians') || $hasTable('students'))) {
            try {
                $semCols = $getCols('seminarians');
                $stuCols = $getCols('students');
                $upCols = $getCols('user_profiles');

                $nameParts = [];
                $searchConds = ['u.username LIKE ?'];
                if (!empty($stuCols['full_name'])) {
                    $nameParts[] = "NULLIF(TRIM(stu.full_name), '')";
                    $searchConds[] = "COALESCE(stu.full_name, '') LIKE ?";
                }
                if (!empty($stuCols['first_name']) && !empty($stuCols['last_name'])) {
                    $nameParts[] = "NULLIF(TRIM(CONCAT_WS(' ', stu.first_name, stu.last_name)), '')";
                    $searchConds[] = "COALESCE(stu.first_name, '') LIKE ?";
                    $searchConds[] = "COALESCE(stu.last_name, '') LIKE ?";
                }
                if (!empty($upCols['full_name'])) {
                    $nameParts[] = "NULLIF(TRIM(up.full_name), '')";
                    $searchConds[] = "COALESCE(up.full_name, '') LIKE ?";
                }
                if (!empty($upCols['first_name']) && !empty($upCols['last_name'])) {
                    $nameParts[] = "NULLIF(TRIM(CONCAT_WS(' ', up.first_name, up.last_name)), '')";
                    $searchConds[] = "COALESCE(up.first_name, '') LIKE ?";
                    $searchConds[] = "COALESCE(up.last_name, '') LIKE ?";
                }
                $nameParts[] = 'u.username';
                $nameExpr = 'COALESCE(' . implode(', ', $nameParts) . ')';

                $idParts = [];
                if (!empty($stuCols['student_no'])) {
                    $idParts[] = "NULLIF(TRIM(stu.student_no), '')";
                    $searchConds[] = "COALESCE(stu.student_no, '') LIKE ?";
                }
                if (!empty($upCols['student_id'])) {
                    $idParts[] = "NULLIF(TRIM(up.student_id), '')";
                    $searchConds[] = "COALESCE(up.student_id, '') LIKE ?";
                }
                $idParts[] = "CONCAT('SEM-', LPAD(sem.id, 4, '0'))";
                $idExpr = 'COALESCE(' . implode(', ', $idParts) . ')';

                $emailParts = [];
                foreach ([
                    'stu' => ['cols' => $stuCols, 'fields' => ['email', 'email_address']],
                    'up' => ['cols' => $upCols, 'fields' => ['email', 'email_address']],
                ] as $alias => $meta) {
                    foreach ($meta['fields'] as $f) {
                        if (!empty($meta['cols'][$f])) {
                            $emailParts[] = "NULLIF(TRIM({$alias}.{$f}), '')";
                            $searchConds[] = "COALESCE({$alias}.{$f}, '') LIKE ?";
                        }
                    }
                }
                $emailExpr = !empty($emailParts) ? ('COALESCE(' . implode(', ', $emailParts) . ", '')") : "''";

                $ylExpr = !empty($semCols['year_level']) ? "COALESCE(NULLIF(TRIM(sem.year_level), ''), 'Seminarian')" : "'Seminarian'";
                $progExpr = !empty($semCols['program']) ? "COALESCE(NULLIF(TRIM(sem.program), ''), 'Formation')" : "'Formation'";

                $joins = "FROM seminarians sem JOIN users u ON u.id = sem.user_id";
                if (!empty($upCols)) {
                    $joins .= " LEFT JOIN user_profiles up ON up.user_id = u.id";
                }
                if (!empty($stuCols)) {
                    $joins .= " LEFT JOIN students stu ON (stu.id = sem.id OR stu.user_id = u.id)";
                }

                $sqlStudents = "SELECT DISTINCT sem.id AS seminarian_id,
                        {$idExpr} AS student_no,
                        {$nameExpr} AS full_name,
                        {$emailExpr} AS email_addr,
                        {$ylExpr} AS year_level,
                        {$progExpr} AS program
                    {$joins}
                    WHERE u.role = 'Student'
                      AND (" . implode(' OR ', $searchConds) . ")
                    ORDER BY full_name ASC
                    LIMIT 6";

                $stmtSt = $conn->prepare($sqlStudents);
                if ($stmtSt) {
                    $types = str_repeat('s', count($searchConds));
                    $params = array_fill(0, count($searchConds), $like);
                    $stmtSt->bind_param($types, ...$params);
                    $stmtSt->execute();
                    $resSt = $stmtSt->get_result();
                    $seenSemIds = [];
                    while ($resSt && ($sr = $resSt->fetch_assoc())) {
                        $sid = (int)$sr['seminarian_id'];
                        if ($sid <= 0 || isset($seenSemIds[$sid])) {
                            continue;
                        }
                        $seenSemIds[$sid] = true;
                        $targetPath = 'modules/seminarian_profile.php?seminarian_id=' . $sid;
                        if ($role === 'Registrar') {
                            $targetPath = 'modules/enrollment_records.php?student_id=' . $sid;
                        } elseif ($role === 'AcademicFormator') {
                            $targetPath = 'modules/afms_student_record.php?student_id=' . $sid;
                        } elseif ($role === 'Cashier') {
                            $targetPath = 'modules/cashier_soa.php?student_id=' . $sid;
                        } elseif ($role === 'SpiritualDirector') {
                            $targetPath = 'modules/sfe_evaluation_form.php?student_id=' . $sid;
                        } elseif ($role === 'HumanFormator') {
                            $targetPath = 'modules/hfe_evaluation_form.php?student_id=' . $sid;
                        } elseif ($role === 'PastoralFormator') {
                            $targetPath = 'modules/pfe_evaluation_form.php?student_id=' . $sid;
                        }
                        $subParts = array_filter([
                            trim((string)($sr['student_no'] ?? '')),
                            trim((string)($sr['year_level'] ?? '')),
                            trim((string)($sr['program'] ?? '')),
                            trim((string)($sr['email_addr'] ?? '')),
                        ], static fn(string $v): bool => $v !== '');
                        $results[] = [
                            'category' => 'Seminarians',
                            'title' => (string)$sr['full_name'],
                            'subtitle' => implode(' • ', $subParts),
                            'url' => $withReturn($targetPath),
                            'icon' => 'fa-solid fa-user-graduate',
                        ];
                    }
                    $stmtSt->close();
                }
            } catch (Throwable $e) {
                error_log('EnformaSys global_search students error: ' . $e->getMessage());
            }
        }

        // 3. Courses / Subjects & Class Schedules (safe against schema variations)
        if ($role === 'Student' && $uid > 0 && $hasTable('student_enrolled_subjects') && $hasTable('subjects')) {
            try {
                $stmtStuId = $conn->prepare("SELECT id FROM seminarians WHERE user_id = ? LIMIT 1");
                $stuId = 0;
                if ($stmtStuId) {
                    $stmtStuId->bind_param('i', $uid);
                    $stmtStuId->execute();
                    $stuId = (int)($stmtStuId->get_result()->fetch_assoc()['id'] ?? 0);
                    $stmtStuId->close();
                }
                if ($stuId > 0) {
                    $sesCols = $getCols('student_enrolled_subjects');
                    $teacherCol = !empty($sesCols['teacher']) ? 'ses.teacher' : (!empty($sesCols['assigned_teacher']) ? 'ses.assigned_teacher' : (!empty($sesCols['instructor']) ? 'ses.instructor' : "''"));
                    $roomCol = !empty($sesCols['room']) ? 'ses.room' : "''";
                    $daysCol = !empty($sesCols['schedule_days']) ? 'ses.schedule_days' : "''";

                    $subConds = ['s.subject_code LIKE ?', 's.subject_name LIKE ?'];
                    $bindVals = [$stuId, $like, $like];
                    $bindTypes = 'iss';
                    if ($roomCol !== "''") {
                        $subConds[] = "COALESCE({$roomCol}, '') LIKE ?";
                        $bindVals[] = $like;
                        $bindTypes .= 's';
                    }
                    if ($teacherCol !== "''") {
                        $subConds[] = "COALESCE({$teacherCol}, '') LIKE ?";
                        $bindVals[] = $like;
                        $bindTypes .= 's';
                    }
                    if ($daysCol !== "''") {
                        $subConds[] = "COALESCE({$daysCol}, '') LIKE ?";
                        $bindVals[] = $like;
                        $bindTypes .= 's';
                    }

                    $sqlMySub = "SELECT DISTINCT s.subject_code, s.subject_name, ses.academic_year, ses.semester, "
                        . "COALESCE(s.units, 3) AS units, {$roomCol} AS room_val, {$teacherCol} AS teacher_val, {$daysCol} AS days_val "
                        . "FROM student_enrolled_subjects ses "
                        . "JOIN subjects s ON s.subject_id = ses.subject_id "
                        . "WHERE ses.student_id = ? AND ses.status <> 'Dropped' "
                        . "AND (" . implode(' OR ', $subConds) . ") "
                        . "ORDER BY ses.academic_year DESC, s.subject_code ASC LIMIT 6";
                    $stmtMySub = $conn->prepare($sqlMySub);
                    if ($stmtMySub) {
                        $stmtMySub->bind_param($bindTypes, ...$bindVals);
                        $stmtMySub->execute();
                        $resMySub = $stmtMySub->get_result();
                        while ($resMySub && ($cr = $resMySub->fetch_assoc())) {
                            $meta = ['AY ' . (string)$cr['academic_year'] . ' (' . (string)$cr['semester'] . ' Sem)'];
                            if (trim((string)$cr['days_val']) !== '') $meta[] = trim((string)$cr['days_val']);
                            if (trim((string)$cr['room_val']) !== '') $meta[] = trim((string)$cr['room_val']);
                            if (trim((string)$cr['teacher_val']) !== '') $meta[] = trim((string)$cr['teacher_val']);
                            $results[] = [
                                'category' => 'Courses',
                                'title' => trim((string)$cr['subject_code'] . ' — ' . (string)$cr['subject_name']),
                                'subtitle' => implode(' • ', $meta),
                                'url' => $withReturn('modules/my_class.php?academic_year=' . urlencode((string)$cr['academic_year']) . '&semester=' . urlencode((string)$cr['semester'])),
                                'icon' => 'fa-solid fa-book-open',
                            ];
                        }
                        $stmtMySub->close();
                    }
                }
            } catch (Throwable $e) {
                error_log('EnformaSys global_search student courses error: ' . $e->getMessage());
            }
        } elseif (in_array($role, ['Registrar', 'Dean', 'Admin', 'Rector', 'AcademicFormator'], true) && $hasTable('subjects')) {
            try {
                $subjCols = $getCols('subjects');
                $archFilter = !empty($subjCols['archived_at']) ? 's.archived_at IS NULL AND ' : '';
                $hasCurrSubj = $hasTable('curriculum_subjects');
                $courseUrl = ($role === 'AcademicFormator') ? 'modules/afms_subjects.php' : 'modules/curriculum_master.php';

                if ($hasCurrSubj) {
                    $csCols = $getCols('curriculum_subjects');
                    $csJoin = "LEFT JOIN curriculum_subjects cs ON cs.subject_id = s.subject_id";
                    $csMeta = !empty($csCols['year_level'])
                        ? "GROUP_CONCAT(DISTINCT NULLIF(TRIM(cs.year_level), '') ORDER BY cs.year_level SEPARATOR ', ')"
                        : "''";
                    $sqlCourse = "SELECT s.subject_id, s.subject_code, s.subject_name, COALESCE(s.units, 3) AS units, {$csMeta} AS stage_labels "
                        . "FROM subjects s {$csJoin} "
                        . "WHERE {$archFilter}(s.subject_code LIKE ? OR s.subject_name LIKE ?) "
                        . "GROUP BY s.subject_id, s.subject_code, s.subject_name, s.units "
                        . "ORDER BY s.subject_code ASC LIMIT 6";
                } else {
                    $sqlCourse = "SELECT s.subject_id, s.subject_code, s.subject_name, COALESCE(s.units, 3) AS units, '' AS stage_labels "
                        . "FROM subjects s "
                        . "WHERE {$archFilter}(s.subject_code LIKE ? OR s.subject_name LIKE ?) "
                        . "ORDER BY s.subject_code ASC LIMIT 6";
                }

                $stmtCourse = $conn->prepare($sqlCourse);
                if ($stmtCourse) {
                    $stmtCourse->bind_param('ss', $like, $like);
                    $stmtCourse->execute();
                    $resCourse = $stmtCourse->get_result();
                    while ($resCourse && ($cr = $resCourse->fetch_assoc())) {
                        $unitsStr = rtrim(rtrim(number_format((float)$cr['units'], 1, '.', ''), '0'), '.');
                        $stages = trim((string)($cr['stage_labels'] ?? ''));
                        $subtitleParts = [($unitsStr !== '' ? $unitsStr : '3') . ' units'];
                        if ($stages !== '') {
                            $subtitleParts[] = $stages;
                        }
                        $results[] = [
                            'category' => 'Courses',
                            'title' => trim((string)$cr['subject_code'] . ' — ' . (string)$cr['subject_name']),
                            'subtitle' => implode(' • ', $subtitleParts),
                            'url' => $withReturn($courseUrl),
                            'icon' => 'fa-solid fa-book',
                        ];
                    }
                    $stmtCourse->close();
                }
            } catch (Throwable $e) {
                error_log('EnformaSys global_search staff courses error: ' . $e->getMessage());
            }
        }

        // 4. Schedules & Events (`timetable` active events; visibility-aware)
        if ($hasTable('timetable')) {
            try {
                $ttCols = $getCols('timetable');
                $ttConds = ["event LIKE ?"];
                $ttBind = [$like];
                $ttTypes = 's';
                if (!empty($ttCols['location'])) {
                    $ttConds[] = "COALESCE(location, '') LIKE ?";
                    $ttBind[] = $like;
                    $ttTypes .= 's';
                }
                if (!empty($ttCols['type'])) {
                    $ttConds[] = "COALESCE(type, '') LIKE ?";
                    $ttBind[] = $like;
                    $ttTypes .= 's';
                }
                if (!empty($ttCols['note'])) {
                    $ttConds[] = "COALESCE(note, '') LIKE ?";
                    $ttBind[] = $like;
                    $ttTypes .= 's';
                }

                $ttWhere = [];
                if (!empty($ttCols['archived_at'])) {
                    $ttWhere[] = 'archived_at IS NULL';
                }
                if (!empty($ttCols['visibility']) && !in_array($role, ['Admin', 'Dean', 'Rector'], true)) {
                    $ttWhere[] = "COALESCE(visibility, 'all') <> 'admin_only'";
                }
                $ttWhere[] = '(' . implode(' OR ', $ttConds) . ')';

                $locSel = !empty($ttCols['location']) ? 'location' : "'' AS location";
                $typeSel = !empty($ttCols['type']) ? 'type' : "'' AS type";
                $sqlEv = "SELECT id, event, {$typeSel}, date, time, {$locSel} FROM timetable WHERE " . implode(' AND ', $ttWhere) . " ORDER BY date DESC, id DESC LIMIT 5";
                $stmtEv = $conn->prepare($sqlEv);
                if ($stmtEv) {
                    $stmtEv->bind_param($ttTypes, ...$ttBind);
                    $stmtEv->execute();
                    $resEv = $stmtEv->get_result();
                    while ($resEv && ($er = $resEv->fetch_assoc())) {
                        $dt = (string)($er['date'] ?? '');
                        $ts = $dt !== '' ? strtotime($dt) : false;
                        $y = $ts ? (int)date('Y', $ts) : (int)date('Y');
                        $m = $ts ? (int)date('n', $ts) : (int)date('n');
                        $dateLabel = $ts ? date('M j, Y', $ts) : $dt;
                        $loc = trim((string)($er['location'] ?? ''));
                        $evType = trim((string)($er['type'] ?? ''));
                        $results[] = [
                            'category' => 'Events',
                            'title' => (string)$er['event'],
                            'subtitle' => trim($dateLabel . ($evType !== '' ? ' • ' . $evType : '') . ($loc !== '' ? ' • ' . $loc : '')),
                            'url' => $withReturn('modules/timetable.php?year=' . $y . '&month=' . $m),
                            'icon' => 'fa-solid fa-calendar-day',
                        ];
                    }
                    $stmtEv->close();
                }
            } catch (Throwable $e) {
                error_log('EnformaSys global_search events error: ' . $e->getMessage());
            }
        }

        ajax_ok([
            'query' => $q,
            'results' => $results,
        ]);
    }

    ajax_error('Unknown action.', 404);
} catch (Throwable $e) {
    error_log('EnformaSys ajax error (' . $action . '): ' . $e->getMessage());
    ajax_error('Server error.', 500);
}
