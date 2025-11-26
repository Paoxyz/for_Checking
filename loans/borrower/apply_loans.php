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

$loan_error = '';
$loan_success = '';

// Fetch active approved loan check
$stmt = $pdo->prepare("
    SELECT l.*, COALESCE(SUM(s.total_due - IFNULL(s.paid_amount,0)),0) AS remaining
    FROM loans l
    LEFT JOIN loan_schedule s ON l.id = s.loan_id
    WHERE l.user_id = ? AND l.status IN ('Pending','Approved')
    GROUP BY l.id
    HAVING remaining > 0
");
$stmt->execute([$_SESSION['user_id']]);
$active_loan = $stmt->fetch();

// Fetch Approved Lenders
$stmt = $pdo->query("SELECT id, name FROM lenders WHERE status = 'Approved' ORDER BY name ASC");
$available_lenders = $stmt->fetchAll();

// Handle loan submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$active_loan) {
    $amount = floatval($_POST['amount'] ?? 0);
    $term = intval($_POST['term'] ?? 0);
    $type = trim($_POST['loan_type'] ?? '');
    $lender_id = intval($_POST['lender_id'] ?? 0);
    
    // Practical Fields
    $reason = trim($_POST['reason'] ?? '');
    $account_info = trim($_POST['account_info'] ?? '');
    $full_purpose = "Reason: " . $reason . " | Disbursement: " . $account_info;

    // Interest Logic
    $interest = 5; 
    if ($term > 12) $interest = 7;
    if ($term > 24) $interest = 9;
    if ($term > 36) $interest = 11;
    if ($term > 48) $interest = 13;

    $errors = [];
    if ($amount <= 0) $errors[] = "Enter a valid loan amount.";
    if ($term <= 0) $errors[] = "Select a valid payment term.";
    if ($type === '') $errors[] = "Select a loan type.";
    if ($lender_id <= 0) $errors[] = "Please select a Lender.";
    if (empty($reason)) $errors[] = "Please tell the lender why you need this loan.";
    if (empty($account_info)) $errors[] = "Please provide an account to receive the funds.";

    if (!$errors) {
        $loan_id = 'LN-' . strtoupper(substr(md5(time() . $_SESSION['user_id']), 0, 6));

        // Insert
        $stmt = $pdo->prepare("INSERT INTO loans (user_id, lender_id, loan_id, amount, term, interest_rate, loan_type, purpose, status, created_at)
                                VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'Pending', NOW())");
        $ok = $stmt->execute([$_SESSION['user_id'], $lender_id, $loan_id, $amount, $term, $interest, $type, $full_purpose]);

        if ($ok) {
            $loan_db_id = $pdo->lastInsertId();

            // Schedule Generation
            $total_interest = $amount * ($interest / 100);
            $total_payable = $amount + $total_interest;
            $monthly_payment = $total_payable / $term;

            for ($i = 1; $i <= $term; $i++) {
                $due_date = date('Y-m-d', strtotime("+$i month"));
                $stmt2 = $pdo->prepare("INSERT INTO loan_schedule (loan_id, installment_no, due_date, total_due, paid_amount, status)
                                        VALUES (?, ?, ?, ?, 0, 'Pending')");
                $stmt2->execute([$loan_db_id, $i, $due_date, $monthly_payment]);
            }
            
            // Notify Lender
            $stmt = $pdo->prepare("INSERT INTO notifications (lender_id, message, type, created_at) VALUES (?, ?, 'lender', NOW())");
            $msg = "New application ($loan_id) from $username for ₱" . number_format($amount);
            $stmt->execute([$lender_id, $msg]);

            $loan_success = "Application submitted! Waiting for lender approval.";
            $_SESSION['message'] = ['text' => $loan_success, 'type' => 'success'];
            header("Location: borrowerDashboard.php");
            exit;
        } else {
            $loan_error = "Database error. Please try again.";
        }
    } else {
        $loan_error = implode("<br>", $errors);
    }
}

// Fetch history
$stmt = $pdo->prepare("SELECT * FROM loans WHERE user_id = ? ORDER BY created_at DESC");
$stmt->execute([$_SESSION['user_id']]);
$loans = $stmt->fetchAll();

$loanTypes = ['Personal', 'Business', 'Education', 'Emergency', 'Medical', 'Debt Consolidation'];
?>

<!DOCTYPE html>
<html lang="en" data-bs-theme="light">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Apply Loan | LoanTracker</title>

<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">

<style>
:root {
  --primary: #dc2626; --primary-hover: #b91c1c;
  --secondary: #64748b; --success: #10b981;
  --bg-body: #f8fafc; --card-bg: #ffffff;
  --text-main: #0f172a; --text-muted: #64748b;
  --border-color: #e2e8f0; --shadow: 0 4px 20px rgba(0,0,0,0.04);
}
[data-bs-theme="dark"] {
  --bg-body: #0f172a; --card-bg: #1e293b;
  --text-main: #f8fafc; --text-muted: #94a3b8; --border-color: #334155;
}
body { font-family: 'Plus Jakarta Sans', sans-serif; background-color: var(--bg-body); color: var(--text-main); padding-top: 80px; }

/* UI Components */
.navbar { background-color: var(--card-bg); border-bottom: 1px solid var(--border-color); padding: 15px 0; }
.navbar-brand { font-weight: 800; color: var(--primary); font-size: 1.35rem; }
.content-card { background: var(--card-bg); border: 1px solid var(--border-color); border-radius: 20px; padding: 30px; box-shadow: var(--shadow); }
.card-title { font-weight: 700; margin-bottom: 1.5rem; display: flex; align-items: center; gap: 10px; }

/* Inputs */
.form-label { font-size: 0.75rem; font-weight: 700; color: var(--text-muted); text-transform: uppercase; letter-spacing: 0.5px; }
.form-control, .form-select { padding: 12px 15px; border-radius: 10px; border: 1px solid var(--border-color); background-color: var(--bg-body); color: var(--text-main); font-size: 0.95rem; }
.form-control:focus, .form-select:focus { border-color: var(--primary); box-shadow: 0 0 0 3px rgba(220, 38, 38, 0.1); }
.amount-input-group .input-group-text { background: var(--bg-body); border: 1px solid var(--border-color); border-right: none; color: var(--text-main); font-weight: bold; }
.amount-input-group .form-control { border-left: none; font-size: 1.5rem; font-weight: 700; color: var(--primary); }
.form-control[readonly] { background-color: rgba(0,0,0,0.03); cursor: default; }

/* Calculator Box */
.calc-box { background: rgba(220, 38, 38, 0.03); border: 1px solid rgba(220, 38, 38, 0.1); border-radius: 12px; padding: 20px; }
.calc-label { font-size: 0.7rem; font-weight: 700; color: var(--text-muted); letter-spacing: 0.5px; text-transform: uppercase; display: block; margin-bottom: 4px; }
.calc-value { font-size: 1.1rem; font-weight: 700; color: var(--text-main); border: none; background: transparent; padding: 0; width: 100%; }
.calc-value.large { font-size: 1.5rem; color: var(--primary); }

/* Badges */
.badge-custom { padding: 5px 10px; border-radius: 50px; font-size: 0.75rem; font-weight: 600; }
.bg-soft-success { background-color: rgba(16, 185, 129, 0.1); color: #10b981; }
.bg-soft-warning { background-color: rgba(245, 158, 11, 0.1); color: #d97706; }
.bg-soft-primary { background-color: rgba(220, 38, 38, 0.1); color: var(--primary); }
</style>
</head>
<body>

<nav class="navbar navbar-expand-lg fixed-top">
  <div class="container">
    <a class="navbar-brand" href="borrowerDashboard.php"><i class="fas fa-wallet me-2"></i>LoanTracker</a>
    <div class="d-flex align-items-center gap-3">
      <button id="themeToggle" class="btn btn-link p-0 text-decoration-none fs-5 text-muted"><i class="fas fa-moon"></i></button>
      <a href="borrowerDashboard.php" class="btn btn-light border fw-bold rounded-pill px-3"><i class="fas fa-arrow-left me-2"></i> Dashboard</a>
    </div>
  </div>
</nav>

<div class="container py-4">
  <div class="row justify-content-center">
    <div class="col-lg-8">
        
        <div class="text-center mb-5">
            <h2 class="fw-bold mb-1">New Application</h2>
            <p class="text-muted">Fill in the details to request funding.</p>
        </div>

        <?php if($loan_error): ?>
            <div class="alert alert-danger border-0 shadow-sm rounded-3 mb-4"><i class="fas fa-exclamation-circle me-2"></i> <?= $loan_error ?></div>
        <?php endif; ?>
        
        <?php if($active_loan): ?>
            <div class="alert alert-warning border-0 shadow-sm rounded-3 mb-4 d-flex align-items-center">
                <i class="fas fa-lock me-3 fs-4"></i>
                <div>
                    <h6 class="fw-bold mb-0">Application Locked</h6>
                    <small>You have an active loan. Please settle it before applying again.</small>
                </div>
            </div>
        <?php endif; ?>

        <div class="content-card position-relative">
            <?php if($active_loan): ?>
                <div class="position-absolute top-0 start-0 w-100 h-100 bg-body opacity-50 z-1 rounded-4"></div>
            <?php endif; ?>

            <div class="card-title">
                <div class="bg-soft-primary rounded-circle d-flex align-items-center justify-content-center" style="width:40px; height:40px;"><i class="fas fa-file-invoice-dollar"></i></div>
                <div>Loan Terms</div>
            </div>

            <form method="post" id="loanForm">
                <!-- 1. Terms Selection -->
                <div class="row g-4 mb-4">
                    <div class="col-md-6">
                        <label class="form-label">Lender</label>
                        <select name="lender_id" class="form-select" required>
                            <option value="">-- Choose Investor --</option>
                            <?php foreach($available_lenders as $lender): ?><option value="<?= $lender['id'] ?>"><?= htmlspecialchars($lender['name']) ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Loan Type</label>
                        <select name="loan_type" class="form-select" required>
                            <?php foreach($loanTypes as $lt): ?><option value="<?= $lt ?>"><?= $lt ?></option><?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="row g-4 mb-4">
                    <div class="col-md-12">
                        <label class="form-label">Amount</label>
                        <div class="input-group amount-input-group">
                            <span class="input-group-text">₱</span>
                            <input type="number" name="amount" id="amountInput" class="form-control" min="1000" step="100" placeholder="0.00" required>
                        </div>
                    </div>
                </div>

                <div class="mb-4">
                    <label class="form-label">Repayment Term</label>
                    <select name="term" class="form-select" id="termSelect" required>
                        <option value="3" selected>3 Months</option>
                        <?php for ($i = 6; $i <= 60; $i += 3): ?><option value="<?= $i ?>"><?= $i ?> Months</option><?php endfor; ?>
                    </select>
                    <div class="form-text text-end mt-2" id="interestDisplay">Interest Rate: 5%</div>
                </div>

                <!-- 2. Live Calculator -->
                <div class="calc-box mb-4">
                    <div class="row g-4 text-center">
                        <div class="col-4 border-end border-danger border-opacity-25">
                            <label class="calc-label">Net Proceeds</label>
                            <input type="text" id="netProceeds" class="calc-value text-success" value="₱0.00" readonly>
                            <small class="text-muted" style="font-size: 0.6rem;">(Less 5% Fee)</small>
                        </div>
                        <div class="col-4 border-end border-danger border-opacity-25">
                            <label class="calc-label">Monthly Bill</label>
                            <input type="text" id="monthlyPayment" class="calc-value" value="₱0.00" readonly>
                        </div>
                        <div class="col-4">
                            <label class="calc-label">Total Payment</label>
                            <input type="text" id="totalRepayment" class="calc-value large" value="₱0.00" readonly>
                        </div>
                    </div>
                </div>

                <!-- 3. Practical Details (ADDED THIS SECTION) -->
                <hr class="my-4 border-secondary border-opacity-10">
                <h6 class="fw-bold mb-3 text-secondary"><i class="fas fa-info-circle me-2"></i>Disbursement Details</h6>

                <div class="mb-4">
                    <label class="form-label">Purpose of Loan</label>
                    <textarea name="reason" class="form-control" rows="2" placeholder="Tell the lender why you need this loan (e.g. Tuition Fee, Business Capital)" required></textarea>
                </div>

                <div class="mb-4">
                    <label class="form-label">Disbursement Account</label>
                    <input type="text" name="account_info" class="form-control" placeholder="e.g. GCash: 0917-XXX-XXXX or BDO: 1234-5678-90" required>
                    <div class="form-text">Ensure this account matches your registered name.</div>
                </div>

                <div class="form-check mb-4">
                    <input class="form-check-input" type="checkbox" id="termsCheck" required>
                    <label class="form-check-label small text-muted" for="termsCheck">
                        I confirm the details above are accurate and agree to the Terms.
                    </label>
                </div>

                <button type="submit" class="btn btn-primary w-100 py-3 fw-bold rounded-3 shadow-sm" <?= $active_loan ? 'disabled' : '' ?>>
                    Submit Application <i class="fas fa-paper-plane ms-2"></i>
                </button>
            </form>
        </div>

        <!-- HISTORY TABLE -->
        <?php if($loans): ?>
        <div class="content-card mt-4">
            <div class="card-title">
                <div class="bg-light rounded-circle d-flex align-items-center justify-content-center text-secondary" style="width:40px; height:40px;"><i class="fas fa-history"></i></div>
                <div>Application History</div>
            </div>
            <div class="table-responsive">
                <table class="table align-middle">
                    <thead>
                        <tr class="text-muted small text-uppercase"><th>Ref</th><th>Amount</th><th>Term</th><th>Status</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach($loans as $loan): ?>
                        <tr>
                            <td><div class="fw-bold"><?= htmlspecialchars($loan['loan_id']) ?></div></td>
                            <td class="fw-bold">₱<?= number_format($loan['amount'],2) ?></td>
                            <td><?= $loan['term'] ?> mos</td>
                            <td><span class="badge-custom bg-soft-<?= $loan['status']=='Approved'?'success':($loan['status']=='Rejected'?'danger':'warning') ?>"><?= $loan['status'] ?></span></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php endif; ?>

    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
// Theme Logic
const htmlEl = document.documentElement;
const themeBtn = document.getElementById('themeToggle');
const icon = themeBtn.querySelector('i');
if(localStorage.getItem('theme')==='dark'){ htmlEl.setAttribute('data-bs-theme','dark'); icon.classList.replace('fa-moon', 'fa-sun'); }
themeBtn.addEventListener('click', ()=>{
  const mode = htmlEl.getAttribute('data-bs-theme')==='dark'?'light':'dark';
  htmlEl.setAttribute('data-bs-theme', mode);
  localStorage.setItem('theme', mode);
  icon.classList.toggle('fa-moon'); icon.classList.toggle('fa-sun');
});

// --- CALCULATOR LOGIC ---
const amountInput = document.getElementById('amountInput');
const termSelect = document.getElementById('termSelect');
const netDisplay = document.getElementById('netProceeds');
const monthlyDisplay = document.getElementById('monthlyPayment');
const totalDisplay = document.getElementById('totalRepayment');
const interestText = document.getElementById('interestDisplay');

function calculateLoan() {
    const amount = parseFloat(amountInput.value) || 0;
    const term = parseInt(termSelect.value) || 3;
    
    let rate = 5;
    if (term > 12 && term <= 24) rate = 7;
    else if (term > 24 && term <= 36) rate = 9;
    else if (term > 36 && term <= 48) rate = 11;
    else if (term > 48) rate = 13;

    interestText.textContent = `Interest Rate: ${rate}%`;

    const fee = amount * 0.05;
    const net = amount - fee;
    const totalInterest = amount * (rate / 100);
    const totalPayable = amount + totalInterest;
    const monthly = totalPayable / term;

    netDisplay.value = '₱' + net.toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2});
    monthlyDisplay.value = '₱' + monthly.toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2});
    totalDisplay.value = '₱' + totalPayable.toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2});
}

amountInput.addEventListener('input', calculateLoan);
termSelect.addEventListener('change', calculateLoan);
calculateLoan();
</script>

</body>
</html>