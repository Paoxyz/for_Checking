<?php
session_start();
require_once '../db.php';

// Only borrowers can access
if (empty($_SESSION['user_id']) || $_SESSION['role'] !== 'borrower') {
    header('Location: borrowerLogin.php');
    exit;
}

$user_id = $_SESSION['user_id'];
$username = $_SESSION['user_name'] ?? 'Borrower';

$payment_error = '';
$payment_success = false;
$receipt_data = []; // Store data for the receipt

// Fetch active approved loan with remaining balance
$stmt = $pdo->prepare("
    SELECT l.*, 
           COALESCE(SUM(s.total_due - IFNULL(s.paid_amount,0)),0) AS remaining_balance
    FROM loans l
    LEFT JOIN loan_schedule s ON l.id = s.loan_id
    WHERE l.user_id = ? AND l.status='Approved'
    GROUP BY l.id
    HAVING remaining_balance > 0.01
    ORDER BY l.created_at DESC
    LIMIT 1
");
$stmt->execute([$_SESSION['user_id']]);
$loan = $stmt->fetch();

$next_installment = null;
$remaining_balance = $loan['remaining_balance'] ?? 0;

if ($loan) {
    // Get next unpaid installment for default amount suggestion
    $stmt = $pdo->prepare("SELECT * FROM loan_schedule WHERE loan_id=? AND status != 'Paid' ORDER BY due_date ASC LIMIT 1");
    $stmt->execute([$loan['id']]);
    $next_installment = $stmt->fetch();
}

// Default payment amount logic (Monthly bill or Full Balance)
$default_payment = $remaining_balance;
if ($next_installment) {
    $monthly_bill = $next_installment['total_due'] - $next_installment['paid_amount'];
    // If monthly bill is less than total remaining, suggest monthly bill
    if ($monthly_bill < $remaining_balance) {
        $default_payment = $monthly_bill;
    }
}

// ------------------------------------------
//  HANDLE PAYMENT
// ------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $loan) {
    $amount_paid = floatval($_POST['amount'] ?? 0);
    $payment_date = $_POST['payment_date'] ?? date('Y-m-d');

    if ($amount_paid <= 0) {
        $payment_error = "Enter a valid positive amount.";
    } elseif ($amount_paid > $remaining_balance + 1) { 
        $payment_error = "Amount cannot exceed remaining balance.";
    } else {
        try {
            $pdo->beginTransaction();

            // 1. Record Payment
            $stmt = $pdo->prepare("INSERT INTO payments (loan_id, amount_paid, payment_date, status) VALUES (?, ?, ?, 'Verified')");
            $stmt->execute([$loan['id'], $amount_paid, $payment_date]);
            
            // --- CAPTURE RECEIPT DATA ---
            $receipt_id = $pdo->lastInsertId();
            $receipt_data = [
                'id' => $receipt_id,
                'date' => $payment_date,
                'amount' => $amount_paid,
                'loan_ref' => $loan['loan_id'],
                'borrower' => $username
            ];

            // 2. Waterfall Logic
            $money_to_distribute = $amount_paid;
            $schedStmt = $pdo->prepare("SELECT * FROM loan_schedule WHERE loan_id = ? AND status != 'Paid' ORDER BY due_date ASC");
            $schedStmt->execute([$loan['id']]);
            $schedules = $schedStmt->fetchAll();

            foreach ($schedules as $sched) {
                if ($money_to_distribute <= 0) break;

                $current_due = $sched['total_due'] - $sched['paid_amount'];

                if ($money_to_distribute >= $current_due) {
                    $pdo->prepare("UPDATE loan_schedule SET paid_amount = total_due, status = 'Paid' WHERE id = ?")
                        ->execute([$sched['id']]);
                    $money_to_distribute -= $current_due;
                } else {
                    $new_paid = $sched['paid_amount'] + $money_to_distribute;
                    $pdo->prepare("UPDATE loan_schedule SET paid_amount = ?, status = 'Partially Paid' WHERE id = ?")
                        ->execute([$new_paid, $sched['id']]);
                    $money_to_distribute = 0;
                }
            }

            // 3. Check Completion
            $checkStmt = $pdo->prepare("SELECT SUM(total_due - paid_amount) as balance FROM loan_schedule WHERE loan_id = ?");
            $checkStmt->execute([$loan['id']]);
            $new_balance = $checkStmt->fetchColumn();

            if ($new_balance <= 0) {
                $pdo->prepare("UPDATE loans SET status = 'Completed' WHERE id = ?")->execute([$loan['id']]);
                $remaining_balance = 0;
                $loan = null; 
            } else {
                $remaining_balance = $new_balance;
            }

            $pdo->commit();
            $payment_success = true; // Trigger Success UI

        } catch (Exception $e) {
            $pdo->rollBack();
            $payment_error = "Transaction failed: " . $e->getMessage();
        }
    }
}

// Fetch history
$payments = [];
$history_id = $loan['id'] ?? ($_POST['loan_id'] ?? 0); 
if ($history_id) {
    $stmt = $pdo->prepare("SELECT * FROM payments WHERE loan_id=? ORDER BY payment_date DESC");
    $stmt->execute([$history_id]);
    $payments = $stmt->fetchAll();
}
?>

<!DOCTYPE html>
<html lang="en" data-bs-theme="light">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Make a Payment | LoanTracker</title>

<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">

<style>
    :root {
        --primary: #dc2626; --primary-soft: rgba(220, 38, 38, 0.08);
        --bg-body: #f8fafc; --bg-card: #ffffff; --bg-sidebar: #ffffff;
        --text-main: #0f172a; --text-muted: #64748b; --border: #e2e8f0;
        --sidebar-w: 260px; --shadow: 0 4px 20px rgba(0,0,0,0.03);
    }
    [data-bs-theme="dark"] {
        --bg-body: #0f172a; --bg-card: #1e293b; --bg-sidebar: #1e293b;
        --text-main: #f8fafc; --text-muted: #94a3b8; --border: #334155;
    }
    body { font-family: 'Plus Jakarta Sans', sans-serif; background: var(--bg-body); color: var(--text-main); padding-top: 80px; }

    /* Layout */
    .sidebar { width: var(--sidebar-w); background: var(--bg-sidebar); border-right: 1px solid var(--border); position: fixed; top:0; bottom:0; left:0; z-index: 100; padding: 24px; display: flex; flex-direction: column; }
    .main-content { flex: 1; margin-left: var(--sidebar-w); padding: 40px; width: 100%; }
    
    /* Nav */
    .sidebar-brand { display: flex; align-items: center; gap: 12px; font-size: 1.25rem; font-weight: 800; color: var(--primary); margin-bottom: 40px; padding: 0 12px; }
    .nav-link { padding: 12px 20px; color: var(--text-muted); font-weight: 600; border-radius: 12px; margin-bottom: 4px; display: flex; align-items: center; gap: 12px; transition: 0.2s; }
    .nav-link:hover, .nav-link.active { background: var(--primary-soft); color: var(--primary); }

    /* Cards */
    .card-box { background: var(--bg-card); border: 1px solid var(--border); border-radius: 20px; padding: 40px; box-shadow: var(--shadow); margin-bottom: 30px; }
    
    /* Inputs */
    .form-label { font-size: 0.8rem; font-weight: 700; text-transform: uppercase; color: var(--text-muted); letter-spacing: 0.5px; margin-bottom: 10px; }
    .form-control { padding: 14px 18px; border-radius: 12px; border: 1px solid var(--border); background: var(--bg-body); color: var(--text-main); font-size: 1rem; transition: 0.2s; }
    .form-control:focus { border-color: var(--primary); box-shadow: 0 0 0 4px rgba(220, 38, 38, 0.1); background: var(--bg-card); }
    
    /* Amount Input */
    .amount-wrapper { position: relative; }
    .amount-symbol { position: absolute; left: 18px; top: 50%; transform: translateY(-50%); font-weight: bold; color: var(--text-muted); font-size: 1.2rem; }
    .amount-input { padding-left: 40px; font-size: 1.5rem; font-weight: 700; color: var(--primary); }

    /* Summary Section */
    .balance-card {
        background: linear-gradient(135deg, var(--bg-body), var(--bg-card));
        border: 1px solid var(--border); border-radius: 16px;
        padding: 25px; margin-bottom: 30px;
        display: flex; justify-content: space-between; align-items: center;
    }

    /* Receipt (Hidden) */
    #receiptTicket { display: none; }
    @media print {
        body * { visibility: hidden; }
        .sidebar, .no-print { display: none !important; }
        #receiptTicket, #receiptTicket * { visibility: visible; }
        #receiptTicket {
            position: absolute; top: 0; left: 0; width: 100%;
            display: block; padding: 40px; font-family: monospace;
            border: 2px dashed #000; background: white; color: black;
        }
        .receipt-header { text-align: center; border-bottom: 1px dashed #000; margin-bottom: 20px; padding-bottom: 10px; }
        .receipt-row { display: flex; justify-content: space-between; margin-bottom: 8px; font-size: 14px; }
        .receipt-total { border-top: 1px dashed #000; padding-top: 10px; margin-top: 10px; font-weight: bold; font-size: 18px; text-align: right; }
    }

    @media (max-width: 992px) { .sidebar { display: none; } .main-content { margin-left: 0; padding: 20px; } }
</style>
</head>
<body>

<!-- Sidebar -->
<aside class="sidebar">
    <div class="sidebar-brand"><i class="fas fa-wallet fa-lg"></i> <span>LoanTracker</span></div>
    <nav class="nav flex-column flex-grow-1">
        <a href="borrowerDashboard.php" class="nav-link"><i class="fas fa-th-large"></i> Dashboard</a>
        <a href="apply_loans.php" class="nav-link"><i class="fas fa-plus-circle"></i> Apply for Loan</a>
        <a href="#" class="nav-link active"><i class="fas fa-money-bill-wave"></i> Pay Loan</a>
    </nav>
    <div class="mt-auto"><a href="../logout.php" class="nav-link text-danger"><i class="fas fa-sign-out-alt"></i> Sign Out</a></div>
</aside>

<!-- Main Content -->
<main class="main-content">
    
    <!-- PRINT RECEIPT AREA -->
    <div id="receiptTicket">
        <div class="receipt-header">
            <h2>PAYMENT RECEIPT</h2>
            <p>LoanTracker Systems Inc.</p>
            <p><?= date('F d, Y h:i A') ?></p>
        </div>
        <div class="receipt-body">
            <div class="receipt-row"><span>Ref ID:</span> <strong>#<?= $receipt_data['id'] ?? '---' ?></strong></div>
            <div class="receipt-row"><span>Loan ID:</span> <span><?= $receipt_data['loan_ref'] ?? '---' ?></span></div>
            <div class="receipt-row"><span>Paid By:</span> <span><?= $receipt_data['borrower'] ?? $username ?></span></div>
            <div class="receipt-row"><span>Date:</span> <span><?= $receipt_data['date'] ?? '---' ?></span></div>
        </div>
        <div class="receipt-total">
            AMOUNT PAID: ₱<?= number_format($receipt_data['amount'] ?? 0, 2) ?>
        </div>
        <br><center>*** Payment Verified ***</center>
    </div>

    <div class="d-flex justify-content-between align-items-center mb-5">
        <div>
            <h3 class="fw-bold mb-1">Loan Repayment</h3>
            <p class="text-muted mb-0">Settle your balance securely.</p>
        </div>
        <div class="d-flex align-items-center gap-3">
            <button class="btn btn-light border rounded-circle" id="themeToggle"><i class="fas fa-moon text-muted"></i></button>
            <div class="bg-primary text-white rounded-circle d-flex align-items-center justify-content-center fw-bold shadow-sm" style="width: 40px; height: 40px;">
                <?= strtoupper(substr($username, 0, 1)) ?>
            </div>
        </div>
    </div>

    <div class="row justify-content-center g-5">
        
        <!-- LEFT COLUMN: FORM -->
        <div class="col-lg-7">
            
            <?php if($payment_success): ?>
                <!-- SUCCESS SCREEN -->
                <div class="card-box text-center py-5">
                    <div class="mb-4 text-success opacity-75"><i class="fas fa-check-circle fa-6x"></i></div>
                    <h2 class="fw-bold mb-2">Payment Successful!</h2>
                    <p class="text-muted mb-4 fs-5">You paid <span class="text-dark fw-bold">₱<?= number_format($receipt_data['amount'], 2) ?></span></p>
                    
                    <div class="d-grid gap-3 col-md-8 mx-auto">
                        <button onclick="window.print()" class="btn btn-primary py-3 fw-bold shadow-sm">
                            <i class="fas fa-print me-2"></i> Print Receipt
                        </button>
                        <a href="borrowerDashboard.php" class="btn btn-light border fw-bold py-3">Return to Dashboard</a>
                    </div>
                </div>

            <?php elseif($loan): ?>
                <!-- PAYMENT FORM -->
                <div class="card-box">
                    <div class="d-flex justify-content-between align-items-center mb-4">
                        <h5 class="fw-bold m-0">Payment Details</h5>
                        <span class="badge bg-primary bg-opacity-10 text-primary px-3 py-2 rounded-pill">Active Loan</span>
                    </div>

                    <!-- Balance Summary -->
                    <div class="balance-card">
                        <div>
                            <small class="text-muted d-block text-xs fw-bold text-uppercase mb-1">Total Outstanding</small>
                            <span class="fs-3 fw-800 text-dark">₱<?= number_format($remaining_balance, 2) ?></span>
                        </div>
                        <div class="text-end">
                            <small class="text-muted d-block text-xs fw-bold text-uppercase mb-1">Reference No.</small>
                            <span class="fw-bold text-primary bg-primary bg-opacity-10 px-2 py-1 rounded"><?= htmlspecialchars($loan['loan_id']) ?></span>
                        </div>
                    </div>

                    <!-- Alert for Next Due -->
                    <?php if($next_installment): ?>
                        <div class="alert alert-warning border-0 d-flex align-items-center gap-3 mb-4 p-3 rounded-3 shadow-sm">
                            <div class="bg-white bg-opacity-50 p-2 rounded"><i class="fas fa-clock text-warning"></i></div>
                            <div>
                                <div class="text-xs fw-bold opacity-75 text-uppercase">Upcoming Due</div>
                                <div class="fw-bold text-dark">
                                    ₱<?= number_format(max(0,$next_installment['total_due'] - $next_installment['paid_amount']),2) ?>
                                    <span class="fw-normal text-muted ms-1">by <?= date('M d, Y', strtotime($next_installment['due_date'])) ?></span>
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>

                    <?php if($payment_error): ?>
                        <div class="alert alert-danger border-0 shadow-sm mb-4 text-sm"><i class="fas fa-exclamation-circle me-2"></i> <?= $payment_error ?></div>
                    <?php endif; ?>

                    <form method="post">
                        <input type="hidden" name="loan_id" value="<?= $loan['id'] ?>">

                        <div class="mb-4">
                            <label class="form-label">Amount to Pay</label>
                            <div class="amount-wrapper">
                                <span class="amount-symbol">₱</span>
                                <!-- Updated: Value set to default_payment (Monthly Bill) -->
                                <input type="number" step="0.01" name="amount" class="form-control amount-input" 
                                       required max="<?= $remaining_balance ?>" 
                                       value="<?= $default_payment ?>">
                            </div>
                            <div class="form-text mt-2">Default set to your monthly due. You can change this.</div>
                        </div>

                        <div class="mb-4">
                            <label class="form-label">Payment Date</label>
                            <input type="date" name="payment_date" class="form-control" required value="<?= date('Y-m-d') ?>">
                        </div>

                        <button type="submit" class="btn btn-primary w-100 py-3 fw-bold rounded-3 shadow-sm">
                            Confirm Payment <i class="fas fa-arrow-right ms-2"></i>
                        </button>
                    </form>
                </div>

            <?php else: ?>
                <div class="card-box text-center py-5">
                    <div class="mb-3 opacity-25 text-muted"><i class="fas fa-check-circle fa-4x"></i></div>
                    <h5 class="fw-bold">All Caught Up!</h5>
                    <p class="text-muted small mb-4">You have no active loan balances to pay.</p>
                    <a href="apply_loans.php" class="btn btn-outline-primary rounded-pill px-4 fw-bold">Apply New Loan</a>
                </div>
            <?php endif; ?>
        </div>

        <!-- RIGHT COLUMN: HISTORY -->
        <?php if($payments): ?>
        <div class="col-lg-5 no-print">
             <div class="card-box h-100">
                <h6 class="fw-bold mb-4 pb-2 border-bottom">Payment History</h6>
                <div class="vstack gap-3">
                    <?php foreach($payments as $p): ?>
                    <div class="d-flex justify-content-between align-items-center pb-3 border-bottom">
                        <div class="d-flex gap-3 align-items-center">
                            <div class="bg-light rounded-circle p-3 text-muted"><i class="fas fa-receipt"></i></div>
                            <div style="line-height: 1.2;">
                                <div class="fw-bold text-sm text-dark">Payment</div>
                                <small class="text-muted text-xs"><?= date('M d, Y', strtotime($p['payment_date'])) ?></small>
                            </div>
                        </div>
                        <div class="text-end">
                            <div class="fw-bold text-success">+₱<?= number_format($p['amount_paid'], 2) ?></div>
                            <span class="badge bg-success bg-opacity-10 text-success rounded-pill px-2 text-xs">Verified</span>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
             </div>
        </div>
        <?php endif; ?>

    </div>
</main>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
    const html = document.documentElement;
    const themeBtn = document.getElementById('themeToggle');
    if(localStorage.getItem('theme')==='dark'){ html.setAttribute('data-bs-theme', 'dark'); }
    themeBtn.addEventListener('click', () => {
        const mode = html.getAttribute('data-bs-theme') === 'dark' ? 'light' : 'dark';
        html.setAttribute('data-bs-theme', mode);
        localStorage.setItem('theme', mode);
    });
</script>
</body>
</html>