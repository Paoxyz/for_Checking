<?php
require_once __DIR__ . '/../db.php';
session_start();

// Admin check
if (empty($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../adminLogin.php");
    exit;
}

// Handle actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $uid = (int)($_POST['user_id'] ?? 0);
    $type = $_POST['user_type'] ?? 'borrower'; 

    $table = ($type === 'lender') ? 'lenders' : 'users';

    if ($action === 'approve') {
        $stmt = $pdo->prepare("UPDATE $table SET status = 'Approved' WHERE id = ?");
        $stmt->execute([$uid]);
        $_SESSION['message'] = ['text' => "User approved successfully.", 'type' => 'success'];
    } elseif ($action === 'reject') {
        $stmt = $pdo->prepare("UPDATE $table SET status = 'Rejected' WHERE id = ?");
        $stmt->execute([$uid]);
        $_SESSION['message'] = ['text' => "User rejected.", 'type' => 'warning'];
    } elseif ($action === 'edit') {
        $name = trim($_POST['name']);
        $email = trim($_POST['email']);
        $phone = trim($_POST['phone']);
        $stmt = $pdo->prepare("UPDATE $table SET name = ?, email = ?, phone = ? WHERE id = ?");
        $stmt->execute([$name, $email, $phone, $uid]);
        $_SESSION['message'] = ['text' => "User details updated.", 'type' => 'info'];
    }
    header("Location: verifyusers.php");
    exit;
}

// Flash Messages
$msg_text = ''; $msg_type = '';
if (isset($_SESSION['message'])) {
    $msg_text = $_SESSION['message']['text'];
    $msg_type = $_SESSION['message']['type'];
    unset($_SESSION['message']);
}

// Fetch Data
$sqlBorrowers = "SELECT id, name, email, phone, created_at, id_path, proof_path, selfie_path, status, 'borrower' as type FROM users";
$sqlLenders = "SELECT id, name, email, phone, created_at, NULL as id_path, NULL as proof_path, NULL as selfie_path, status, 'lender' as type FROM lenders";

try {
    $stmt = $pdo->query($sqlBorrowers);
    $borrowers = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $stmt = $pdo->query($sqlLenders);
    $lenders = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) { $borrowers = []; $lenders = []; }

$users = array_merge($borrowers, $lenders);

// Filter & Sort
usort($users, function($a, $b) {
    // Prioritize Pending, then by Date
    if ($a['status'] == 'Pending' && $b['status'] != 'Pending') return -1;
    if ($a['status'] != 'Pending' && $b['status'] == 'Pending') return 1;
    return strtotime($b['created_at']) - strtotime($a['created_at']);
});

// Counts
$pendingBorrowers = count(array_filter($users, fn($u) => $u['status'] == 'Pending' && $u['type'] == 'borrower'));
$pendingLenders = count(array_filter($users, fn($u) => $u['status'] == 'Pending' && $u['type'] == 'lender'));
$totalUsers = count($users);
?>
<!DOCTYPE html>
<html lang="en" data-bs-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Verify Users | LoanTracker</title>
    
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

    <style>
        :root {
            --primary: #dc2626; --primary-soft: rgba(220, 38, 38, 0.1);
            --bg-body: #f8fafc; --bg-sidebar: #ffffff; --bg-card: #ffffff;
            --text-main: #0f172a; --text-muted: #64748b;
            --border: #e2e8f0; --sidebar-w: 250px;
            --shadow-sm: 0 1px 2px 0 rgba(0, 0, 0, 0.05);
            --shadow-md: 0 4px 6px -1px rgba(0, 0, 0, 0.1);
        }
        [data-bs-theme="dark"] {
            --bg-body: #0f172a; --bg-sidebar: #1e293b; --bg-card: #1e293b;
            --text-main: #f8fafc; --text-muted: #94a3b8; --border: #334155;
        }
        body { font-family: 'Plus Jakarta Sans', sans-serif; background: var(--bg-body); color: var(--text-main); display: flex; min-height: 100vh; }
        
        /* Sidebar */
        .sidebar { width: var(--sidebar-w); background: var(--bg-sidebar); border-right: 1px solid var(--border); position: fixed; top:0; bottom:0; left:0; z-index: 100; display: flex; flex-direction: column; }
        .sidebar-brand { padding: 24px; font-size: 1.25rem; font-weight: 800; color: var(--primary); display: flex; align-items: center; gap: 10px; }
        .nav-link { padding: 12px 24px; color: var(--text-muted); font-weight: 600; display: flex; align-items: center; gap: 12px; transition: 0.2s; }
        .nav-link:hover, .nav-link.active { background: var(--primary-soft); color: var(--primary); }
        
        .main-content { flex: 1; margin-left: var(--sidebar-w); padding: 30px; width: 100%; }

        /* Verification Cards */
        .user-card {
            background: var(--bg-card); border: 1px solid var(--border); border-radius: 16px;
            box-shadow: var(--shadow-sm); overflow: hidden; height: 100%; display: flex; flex-direction: column;
            transition: transform 0.2s;
        }
        .user-card:hover { transform: translateY(-4px); box-shadow: var(--shadow-md); }
        
        .card-header-custom { padding: 20px; border-bottom: 1px solid var(--border); display: flex; justify-content: space-between; align-items: start; }
        .card-body-custom { padding: 20px; flex: 1; }
        .card-footer-custom { padding: 16px 20px; border-top: 1px solid var(--border); background: rgba(0,0,0,0.01); display: flex; gap: 10px; }

        /* Badges & Icons */
        .role-badge { padding: 4px 10px; border-radius: 6px; font-size: 0.7rem; font-weight: 700; text-transform: uppercase; }
        .role-borrower { background: rgba(59, 130, 246, 0.1); color: #2563eb; }
        .role-lender { background: rgba(147, 51, 234, 0.1); color: #7e22ce; }
        
        .status-badge { padding: 4px 10px; border-radius: 50px; font-size: 0.75rem; font-weight: 600; display: flex; align-items: center; gap: 6px; }
        .status-Pending { background: #fff7ed; color: #c2410c; border: 1px solid #ffedd5; }
        .status-Approved { background: #f0fdf4; color: #15803d; border: 1px solid #dcfce7; }
        .status-Rejected { background: #fef2f2; color: #b91c1c; border: 1px solid #fee2e2; }
        .dot { width: 6px; height: 6px; border-radius: 50%; background: currentColor; }

        /* Images */
        .doc-thumb {
            width: 60px; height: 60px; border-radius: 8px; object-fit: cover; 
            border: 1px solid var(--border); cursor: zoom-in; transition: 0.2s;
        }
        .doc-thumb:hover { transform: scale(1.1); border-color: var(--primary); }

        /* KPI Cards */
        .kpi-box { background: var(--bg-card); border: 1px solid var(--border); padding: 16px 20px; border-radius: 12px; display: flex; align-items: center; justify-content: space-between; }

        @media (max-width: 992px) { .sidebar { display: none; } .main-content { margin-left: 0; } }
    </style>
</head>
<body>

<!-- SIDEBAR -->
<aside class="sidebar">
    <div class="sidebar-brand"><i class="fas fa-shield-alt"></i> AdminPanel</div>
    <nav class="flex-grow-1">
        <a href="adminDashboard.php" class="nav-link"><i class="fas fa-th-large"></i> Dashboard</a>
        <a href="loans.php" class="nav-link"><i class="fas fa-file-contract"></i> Loan Management</a>
        <a href="adminPayments.php" class="nav-link"><i class="fas fa-money-bill-wave"></i> Payments</a>
        <a href="#" class="nav-link active"><i class="fas fa-users-cog"></i> Verification</a>
    </nav>
    <div class="p-4"><a href="../logout.php" class="btn btn-outline-danger w-100 fw-bold"><i class="fas fa-sign-out-alt me-2"></i> Logout</a></div>
</aside>

<!-- MAIN CONTENT -->
<main class="main-content">
    
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h4 class="fw-bold mb-0">User Verification</h4>
            <p class="text-muted small mb-0">Review identity documents and approve accounts.</p>
        </div>
        <button class="btn btn-light border rounded-circle" id="themeToggle"><i class="fas fa-moon text-muted"></i></button>
    </div>

    <?php if($msg_text): ?>
        <div class="alert alert-<?= $msg_type ?> alert-dismissible fade show border-0 shadow-sm rounded-3 mb-4 small">
            <i class="fas fa-info-circle me-2"></i> <?= $msg_text ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- KPI SUMMARY -->
    <div class="row g-3 mb-4">
        <div class="col-md-4">
            <div class="kpi-box">
                <div>
                    <h6 class="text-muted small fw-bold mb-1 text-uppercase">Pending Borrowers</h6>
                    <h3 class="fw-bold mb-0"><?= $pendingBorrowers ?></h3>
                </div>
                <div class="bg-primary bg-opacity-10 text-primary rounded-circle p-3"><i class="fas fa-user-clock"></i></div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="kpi-box">
                <div>
                    <h6 class="text-muted small fw-bold mb-1 text-uppercase">Pending Lenders</h6>
                    <h3 class="fw-bold mb-0"><?= $pendingLenders ?></h3>
                </div>
                <div class="bg-warning bg-opacity-10 text-warning rounded-circle p-3"><i class="fas fa-briefcase"></i></div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="kpi-box">
                <div>
                    <h6 class="text-muted small fw-bold mb-1 text-uppercase">Total Users</h6>
                    <h3 class="fw-bold mb-0"><?= $totalUsers ?></h3>
                </div>
                <div class="bg-success bg-opacity-10 text-success rounded-circle p-3"><i class="fas fa-users"></i></div>
            </div>
        </div>
    </div>

    <!-- USER GRID -->
    <?php if(empty($users)): ?>
        <div class="text-center py-5 text-muted bg-white rounded-3 border">
            <i class="fas fa-check-circle fs-1 mb-3 text-success opacity-50"></i>
            <h5>All Caught Up!</h5>
            <p class="small">No users found.</p>
        </div>
    <?php else: ?>
        <div class="row g-4">
        <?php foreach($users as $u): ?>
            <div class="col-xl-4 col-md-6">
                <div class="user-card">
                    <div class="card-header-custom">
                        <div>
                            <h6 class="fw-bold mb-1"><?= htmlspecialchars($u['name']) ?></h6>
                            <span class="role-badge role-<?= strtolower($u['type']) ?>"><?= $u['type'] ?></span>
                        </div>
                        <span class="status-badge status-<?= $u['status'] ?>">
                            <span class="dot"></span> <?= $u['status'] ?>
                        </span>
                    </div>
                    
                    <div class="card-body-custom">
                        <div class="d-flex flex-column gap-2 mb-3">
                            <div class="d-flex align-items-center gap-2 text-sm text-muted">
                                <i class="fas fa-envelope fa-fw"></i> <?= htmlspecialchars($u['email']) ?>
                            </div>
                            <div class="d-flex align-items-center gap-2 text-sm text-muted">
                                <i class="fas fa-phone fa-fw"></i> <?= htmlspecialchars($u['phone']) ?>
                            </div>
                            <div class="d-flex align-items-center gap-2 text-sm text-muted">
                                <i class="fas fa-calendar fa-fw"></i> <?= date('M d, Y', strtotime($u['created_at'])) ?>
                            </div>
                        </div>

                        <?php if($u['type'] === 'borrower'): ?>
                            <p class="text-xs fw-bold text-uppercase text-muted mb-2">Submitted Documents</p>
                            <div class="d-flex gap-2">
                                <?php if(!empty($u['id_path'])): ?>
                                    <a href="../<?= htmlspecialchars($u['id_path']) ?>" target="_blank">
                                        <img src="../<?= htmlspecialchars($u['id_path']) ?>" class="doc-thumb" title="Valid ID">
                                    </a>
                                <?php endif; ?>
                                <?php if(!empty($u['proof_path'])): ?>
                                    <a href="../<?= htmlspecialchars($u['proof_path']) ?>" target="_blank">
                                        <img src="../<?= htmlspecialchars($u['proof_path']) ?>" class="doc-thumb" title="Proof of Income">
                                    </a>
                                <?php endif; ?>
                                <?php if(!empty($u['selfie_path'])): ?>
                                    <a href="../<?= htmlspecialchars($u['selfie_path']) ?>" target="_blank">
                                        <img src="../<?= htmlspecialchars($u['selfie_path']) ?>" class="doc-thumb" title="Selfie">
                                    </a>
                                <?php endif; ?>
                                <?php if(empty($u['id_path']) && empty($u['proof_path'])): ?>
                                    <span class="text-muted text-xs fst-italic">No documents uploaded.</span>
                                <?php endif; ?>
                            </div>
                        <?php else: ?>
                            <div class="alert alert-light border text-center text-xs text-muted py-2 mb-0">
                                <i class="fas fa-info-circle me-1"></i> Lenders do not require document verification.
                            </div>
                        <?php endif; ?>
                    </div>

                    <div class="card-footer-custom">
                        <form method="post" class="d-flex gap-2 w-100">
                            <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                            <input type="hidden" name="user_type" value="<?= $u['type'] ?>">
                            
                            <?php if($u['status'] === 'Pending'): ?>
                                <button type="submit" name="action" value="approve" class="btn btn-success btn-sm flex-grow-1 fw-bold">Approve</button>
                                <button type="submit" name="action" value="reject" class="btn btn-outline-danger btn-sm fw-bold">Reject</button>
                            <?php else: ?>
                                <button type="button" class="btn btn-light btn-sm flex-grow-1 border text-muted" disabled>Processed</button>
                            <?php endif; ?>
                            
                            <button type="button" class="btn btn-light border btn-sm text-primary" data-bs-toggle="modal" data-bs-target="#editModal<?= $u['type'].$u['id'] ?>">
                                <i class="fas fa-edit"></i>
                            </button>
                        </form>
                    </div>
                </div>
            </div>

            <!-- Edit Modal (Inside Loop) -->
            <div class="modal fade" id="editModal<?= $u['type'].$u['id'] ?>" tabindex="-1">
                <div class="modal-dialog modal-dialog-centered">
                    <form method="post" class="modal-content border-0 shadow">
                        <div class="modal-header border-bottom-0 pb-0">
                            <h6 class="modal-title fw-bold">Edit <?= ucfirst($u['type']) ?></h6>
                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                        </div>
                        <div class="modal-body">
                            <input type="hidden" name="action" value="edit">
                            <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                            <input type="hidden" name="user_type" value="<?= $u['type'] ?>">
                            
                            <div class="mb-3">
                                <label class="form-label small fw-bold text-muted">Name</label>
                                <input type="text" name="name" class="form-control" value="<?= htmlspecialchars($u['name']) ?>" required>
                            </div>
                            <div class="mb-3">
                                <label class="form-label small fw-bold text-muted">Email</label>
                                <input type="email" name="email" class="form-control" value="<?= htmlspecialchars($u['email']) ?>" required>
                            </div>
                            <div class="mb-3">
                                <label class="form-label small fw-bold text-muted">Phone</label>
                                <input type="text" name="phone" class="form-control" value="<?= htmlspecialchars($u['phone']) ?>" required>
                            </div>
                        </div>
                        <div class="modal-footer border-top-0 pt-0">
                            <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" class="btn btn-primary px-4">Save</button>
                        </div>
                    </form>
                </div>
            </div>

        <?php endforeach; ?>
        </div>
    <?php endif; ?>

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