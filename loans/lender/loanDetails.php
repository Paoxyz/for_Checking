<?php
session_start();
require_once "../db.php";

if (!isset($_SESSION['lender_id']) || !isset($_GET['id'])) {
    header("Location: lenderDashboard.php");
    exit;
}

$lender_id = $_SESSION['lender_id'];
$loan_id = $_GET['id'];

// 1. Fetch Loan Details (Secure check: lender_id must match)
$stmt = $pdo->prepare("
    SELECT l.*, u.name as borrower_name, u.email as borrower_email, u.phone as borrower_phone 
    FROM loans l 
    JOIN users u ON l.user_id = u.id 
    WHERE l.id = ? AND l.lender_id = ?
");
$stmt->execute([$loan_id, $lender_id]);
$loan = $stmt->fetch();

if (!$loan) {
    die("Loan not found or access denied.");
}

// 2. Fetch Payments for this loan
$stmt = $pdo->prepare("SELECT * FROM payments WHERE loan_id = ? ORDER BY payment_date DESC");
$stmt->execute([$loan_id]);
$payments = $stmt->fetchAll();

// Calculate Total Paid
$total_paid = 0;
foreach($payments as $p) $total_paid += $p['amount_paid'];

// Progress
$total_due = $loan['amount'] + ($loan['amount'] * ($loan['interest_rate'] / 100));
$progress = ($total_due > 0) ? ($total_paid / $total_due) * 100 : 0;

?>
<!DOCTYPE html>
<html lang="en" data-bs-theme="light">
<head>
    <meta charset="UTF-8">
    <title>Loan #<?= $loan_id ?> | Lender Portal</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body { font-family: 'Inter', sans-serif; background: #f3f4f6; padding: 20px; }
        .card-custom { border:none; border-radius: 16px; box-shadow: 0 4px 20px rgba(0,0,0,0.05); background: #fff; padding: 30px; height: 100%; }
        .info-label { font-size: 0.85rem; color: #6b7280; font-weight: 600; text-transform: uppercase; letter-spacing: 0.5px; }
        .info-val { font-size: 1.1rem; font-weight: 600; color: #111827; }
        .progress { height: 10px; border-radius: 5px; background-color: #e5e7eb; }
    </style>
</head>
<body>

<div class="container" style="max-width: 1000px;">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <a href="myLoans.php" class="text-decoration-none text-secondary fw-bold">
            <i class="fas fa-arrow-left me-2"></i> Back to List
        </a>
        <?php if($loan['status'] === 'Pending'): ?>
            <button class="btn btn-success"><i class="fas fa-check me-2"></i> Approve Loan</button>
        <?php endif; ?>
    </div>

    <div class="row g-4">
        <!-- Left Column: Loan Info -->
        <div class="col-md-8">
            <div class="card-custom">
                <div class="d-flex justify-content-between mb-4">
                    <div>
                        <h3 class="fw-bold mb-1">Loan #<?= $loan['id'] ?></h3>
                        <span class="badge bg-secondary"><?= $loan['status'] ?></span>
                    </div>
                    <div class="text-end">
                        <div class="text-muted small">Total Amount</div>
                        <div class="fs-3 fw-bold text-primary">$<?= number_format($loan['amount'], 2) ?></div>
                    </div>
                </div>

                <div class="row g-4 mb-4">
                    <div class="col-sm-6">
                        <div class="info-label">Borrower</div>
                        <div class="info-val"><?= htmlspecialchars($loan['borrower_name']) ?></div>
                        <div class="small text-muted"><?= htmlspecialchars($loan['borrower_email']) ?></div>
                    </div>
                    <div class="col-sm-6">
                        <div class="info-label">Phone</div>
                        <div class="info-val"><?= htmlspecialchars($loan['borrower_phone'] ?: 'N/A') ?></div>
                    </div>
                    <div class="col-sm-6">
                        <div class="info-label">Interest Rate</div>
                        <div class="info-val text-danger"><?= $loan['interest_rate'] ?>%</div>
                    </div>
                    <div class="col-sm-6">
                        <div class="info-label">Term</div>
                        <div class="info-val"><?= $loan['months'] ?? 12 ?> Months</div>
                    </div>
                </div>

                <hr class="opacity-25 my-4">

                <h5 class="fw-bold mb-3">Repayment Progress</h5>
                <div class="d-flex justify-content-between small mb-1">
                    <span>Paid: $<?= number_format($total_paid, 2) ?></span>
                    <span>Total Due: $<?= number_format($total_due, 2) ?></span>
                </div>
                <div class="progress mb-4">
                    <div class="progress-bar bg-success" style="width: <?= min(100, $progress) ?>%"></div>
                </div>

                <h5 class="fw-bold mb-3">Payment History</h5>
                <?php if(count($payments) > 0): ?>
                    <table class="table table-sm table-borderless">
                        <thead class="text-muted border-bottom">
                            <tr>
                                <th>Date</th>
                                <th>Reference</th>
                                <th class="text-end">Amount</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach($payments as $pay): ?>
                            <tr>
                                <td><?= date('M d, Y', strtotime($pay['payment_date'])) ?></td>
                                <td class="text-muted font-monospace small">REF-<?= $pay['id'] ?></td>
                                <td class="text-end fw-bold text-success">+$<?= number_format($pay['amount_paid'], 2) ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php else: ?>
                    <div class="alert alert-light text-center text-muted border">No payments recorded yet.</div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Right Column: Summary / Actions -->
        <div class="col-md-4">
            <div class="card-custom bg-dark text-white">
                <h5 class="fw-bold mb-4">Lender Actions</h5>
                <p class="small text-white-50">Manage this loan record. Ensure all offline payments are verified before updating.</p>
                
                <div class="d-grid gap-2">
                    <button class="btn btn-primary">
                        <i class="fas fa-download me-2"></i> Download Agreement
                    </button>
                    <button class="btn btn-outline-light">
                        <i class="fas fa-envelope me-2"></i> Email Borrower
                    </button>
                </div>

                <hr class="border-secondary my-4">
                
                <div class="small text-white-50">
                    <div><strong>Created:</strong> <?= date('F d, Y', strtotime($loan['created_at'])) ?></div>
                    <div class="mt-1"><strong>Last Update:</strong> <?= date('F d, Y') ?></div>
                </div>
            </div>
        </div>
    </div>
</div>

</body>
</html>