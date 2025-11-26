<?php
require_once '../db.php';
session_start();

// Check if borrower is logged in
if (empty($_SESSION['user_id']) || $_SESSION['role'] !== 'borrower') {
    header('Location: borrowerLogin.php');
    exit;
}

$user_id = $_SESSION['user_id'];

// 1. Handle "Mark All as Read" Action
if (isset($_GET['action']) && $_GET['action'] === 'read_all') {
    $stmt = $pdo->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = ?");
    $stmt->execute([$user_id]);
    // Redirect to remove query param
    header("Location: borrowerDashboard.php");
    exit;
}

// 2. Handle Flash Messages
$msg_type = '';
$msg_text = '';
if (isset($_SESSION['message'])) {
    $msg_type = $_SESSION['message']['type'];
    $msg_text = $_SESSION['message']['text'];
    unset($_SESSION['message']);
}

// Fetch user info
$stmt = $pdo->prepare("SELECT name, email, phone, status, password FROM users WHERE id = ?");
$stmt->execute([$user_id]);
$user = $stmt->fetch();
$status = $user['status'];
$_SESSION['user_name'] = $user['name'];

// Handle profile update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_profile'])) {
    $name = trim($_POST['name']);
    $email = trim($_POST['email']);
    $phone = trim($_POST['phone']);
    $password = $_POST['password'];

    if ($password !== '') {
        $hashed = password_hash($password, PASSWORD_DEFAULT);
        $pdo->prepare("UPDATE users SET name=?, email=?, phone=?, password=? WHERE id=?")
            ->execute([$name, $email, $phone, $hashed, $user_id]);
    } else {
        $pdo->prepare("UPDATE users SET name=?, email=?, phone=? WHERE id=?")
            ->execute([$name, $email, $phone, $user_id]);
    }
    $_SESSION['user_name'] = $name;
    header("Location: borrowerDashboard.php");
    exit;
}

// ----------------------
// KPI CALCULATIONS
// ----------------------
$stmt = $pdo->prepare("SELECT COALESCE(SUM(amount),0) FROM loans WHERE user_id = ? AND status IN ('Approved','Completed')");
$stmt->execute([$user_id]);
$totalBorrowed = $stmt->fetchColumn();

$stmt = $pdo->prepare("
    SELECT COALESCE(SUM(ls.total_due - ls.paid_amount), 0)
    FROM loan_schedule ls
    JOIN loans l ON ls.loan_id = l.id
    WHERE l.user_id = ? AND l.status = 'Approved'
");
$stmt->execute([$user_id]);
$totalOutstanding = $stmt->fetchColumn();

$stmt = $pdo->prepare("
    SELECT MIN(ls.due_date) 
    FROM loan_schedule ls
    JOIN loans l ON ls.loan_id = l.id
    WHERE l.user_id = ? AND l.status = 'Approved' AND ls.status != 'Paid'
");
$stmt->execute([$user_id]);
$nextDueDate = $stmt->fetchColumn(); 
$nextDueDateDisplay = $nextDueDate ? date('M d, Y', strtotime($nextDueDate)) : 'No Due Date';

$stmt = $pdo->prepare("SELECT COUNT(*) FROM loans WHERE user_id = ? AND status = 'Approved'");
$stmt->execute([$user_id]);
$activeLoansCount = $stmt->fetchColumn();

// ----------------------
// FETCH LOANS LIST
// ----------------------
$stmt = $pdo->prepare("
    SELECT l.*, 
           COALESCE(SUM(p.amount_paid), 0) as total_paid_so_far
    FROM loans l
    LEFT JOIN payments p ON l.id = p.loan_id
    WHERE l.user_id = ? 
    GROUP BY l.id
    ORDER BY l.created_at DESC
");
$stmt->execute([$user_id]);
$loans = $stmt->fetchAll();

// ----------------------
// FETCH NOTIFICATIONS (Smart Logic)
// ----------------------
// 1. Count Unread
$stmt = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0");
$stmt->execute([$user_id]);
$unreadCount = $stmt->fetchColumn();

// 2. Fetch List (Limit 7)
$stmt = $pdo->prepare("SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 7");
$stmt->execute([$user_id]);
$notifications = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en" data-bs-theme="light">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Borrower Dashboard</title>

<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">

<style>
:root {
  --primary: #dc2626;
  --primary-hover: #b91c1c;
  --secondary: #64748b;
  --success: #10b981;
  --bg-body: #f8fafc;
  --card-bg: #ffffff;
  --text-main: #0f172a;
  --text-muted: #64748b;
  --border-color: #e2e8f0;
  --shadow-sm: 0 1px 2px 0 rgba(0, 0, 0, 0.05);
  --shadow-md: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06);
  --shadow-lg: 0 10px 15px -3px rgba(0, 0, 0, 0.1), 0 4px 6px -2px rgba(0, 0, 0, 0.05);
}

[data-bs-theme="dark"] {
  --bg-body: #0f172a;
  --card-bg: #1e293b;
  --text-main: #f8fafc;
  --text-muted: #94a3b8;
  --border-color: #334155;
  --shadow-sm: none;
  --shadow-md: none;
  --shadow-lg: 0 10px 15px -3px rgba(0, 0, 0, 0.5);
}

body {
  font-family: 'Plus Jakarta Sans', sans-serif;
  background-color: var(--bg-body);
  color: var(--text-main);
  padding-top: 80px;
}

/* NAVBAR */
.navbar {
  background-color: var(--card-bg);
  border-bottom: 1px solid var(--border-color);
  padding: 15px 0;
  backdrop-filter: blur(8px);
}
.navbar-brand {
  font-weight: 800;
  color: var(--primary);
  font-size: 1.35rem;
  letter-spacing: -0.5px;
}

/* KPI CARDS */
.kpi-card {
  background: var(--card-bg);
  border: 1px solid var(--border-color);
  border-radius: 16px;
  padding: 24px;
  height: 100%;
  transition: all 0.3s ease;
  box-shadow: var(--shadow-sm);
}
.kpi-card:hover {
  transform: translateY(-3px);
  box-shadow: var(--shadow-md);
  border-color: var(--primary);
}

/* LOAN CARDS */
.loan-card {
  background: var(--card-bg);
  border: 1px solid var(--border-color);
  border-radius: 20px;
  overflow: hidden;
  margin-bottom: 24px;
  box-shadow: var(--shadow-sm);
  transition: transform 0.3s cubic-bezier(0.175, 0.885, 0.32, 1.275), box-shadow 0.3s ease; 
  cursor: default;
}
.loan-card:hover {
  transform: scale(1.03); 
  box-shadow: var(--shadow-lg);
  z-index: 10;
  border-color: rgba(220, 38, 38, 0.3);
}
.loan-header {
  padding: 20px 24px;
  border-bottom: 1px solid var(--border-color);
  background: linear-gradient(to right, rgba(220,38,38,0.02), transparent);
  display: flex;
  justify-content: space-between;
  align-items: center;
}
.loan-body { padding: 24px; }
.detail-item small {
  display: block;
  color: var(--text-muted);
  font-size: 0.7rem;
  text-transform: uppercase;
  font-weight: 700;
  letter-spacing: 0.5px;
  margin-bottom: 4px;
}
.detail-item p { font-weight: 700; font-size: 1.15rem; margin-bottom: 0; color: var(--text-main); }

/* PROGRESS BAR */
.progress {
  height: 8px;
  border-radius: 10px;
  background-color: var(--bg-body);
  margin-top: 15px;
  overflow: hidden;
}
.progress-bar { background-color: var(--primary); border-radius: 10px; }

/* UTILITIES */
.bg-soft-primary { background-color: rgba(220, 38, 38, 0.1); color: var(--primary); }
.bg-soft-success { background-color: rgba(16, 185, 129, 0.1); color: var(--success); }
.bg-soft-warning { background-color: rgba(245, 158, 11, 0.1); color: #d97706; }

/* NOTIFICATION PANEL STYLES */
#notifPanel {
  position: absolute;
  top: 60px;
  right: 0;
  width: 350px;
  background: var(--card-bg);
  border: 1px solid var(--border-color);
  border-radius: 16px;
  box-shadow: 0 10px 40px -10px rgba(0,0,0,0.15);
  display: none;
  z-index: 1000;
  max-height: 450px;
  overflow-y: auto;
  animation: slideDown 0.2s ease;
}
@keyframes slideDown { from { opacity: 0; transform: translateY(-10px); } to { opacity: 1; transform: translateY(0); } }

.notif-item {
    padding: 15px;
    border-bottom: 1px solid var(--border-color);
    display: flex;
    gap: 15px;
    transition: background 0.2s;
    text-decoration: none;
    color: var(--text-main);
}
.notif-item:hover { background-color: rgba(0,0,0,0.02); }
.notif-item:last-child { border-bottom: none; }
.notif-item.unread { background-color: rgba(220, 38, 38, 0.03); }
.notif-item.unread .notif-text { font-weight: 700; }

.notif-icon {
    width: 40px; height: 40px; border-radius: 50%;
    background: var(--bg-body); color: var(--secondary);
    display: flex; align-items: center; justify-content: center;
    flex-shrink: 0;
}
.notif-item.unread .notif-icon { background: rgba(220, 38, 38, 0.1); color: var(--primary); }

/* Theme Toggle */
#themeToggle { border: none; background: transparent; font-size: 22px; cursor: pointer; color: var(--text-muted); padding: 0 15px; }
#themeToggle:hover { color: var(--primary); }
</style>
</head>
<body>

<nav class="navbar navbar-expand-lg fixed-top">
  <div class="container">
    <a class="navbar-brand" href="#">
      <i class="fas fa-wallet me-2"></i>LoanTracker
    </a>
    
    <div class="d-flex align-items-center gap-3">
      <button id="themeToggle" title="Toggle Theme">
        <i class="fas fa-moon"></i>
      </button>
      
      <!-- NOTIFICATION BUTTON -->
      <div class="position-relative">
        <button id="notifBell" class="btn btn-link p-0 text-decoration-none fs-5 text-muted position-relative">
          <i class="fas fa-bell"></i>
          <?php if($unreadCount > 0): ?>
            <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger border border-light">
                <?= $unreadCount > 9 ? '9+' : $unreadCount ?>
            </span>
          <?php endif; ?>
        </button>
        
        <!-- NOTIFICATION DROPDOWN -->
        <div id="notifPanel">
          <div class="d-flex justify-content-between align-items-center p-3 border-bottom sticky-top bg-body">
            <h6 class="fw-bold m-0">Notifications</h6>
            <?php if($unreadCount > 0): ?>
                <a href="?action=read_all" class="small text-primary text-decoration-none fw-bold">Mark all read</a>
            <?php else: ?>
                <span class="small text-muted">All caught up!</span>
            <?php endif; ?>
          </div>

          <?php if(!$notifications): ?>
            <div class="text-center py-5 text-muted">
                <i class="far fa-bell-slash fa-2x mb-3 opacity-25"></i>
                <p class="small mb-0">No notifications yet.</p>
            </div>
          <?php else: ?>
            <?php foreach($notifications as $n): 
                $isUnread = $n['is_read'] == 0;
                // If link is empty, default to #, else use link
                $link = !empty($n['link']) ? $n['link'] : '#'; 
            ?>
              <a href="<?= htmlspecialchars($link) ?>" class="notif-item <?= $isUnread ? 'unread' : '' ?>">
                <div class="notif-icon">
                    <i class="fas <?= $isUnread ? 'fa-envelope' : 'fa-envelope-open' ?>"></i>
                </div>
                <div>
                    <p class="mb-1 small notif-text"><?= htmlspecialchars($n['message']) ?></p>
                    <small class="text-muted" style="font-size:0.7rem">
                        <i class="far fa-clock me-1"></i> <?= date('M d, h:i A', strtotime($n['created_at'])) ?>
                    </small>
                </div>
              </a>
            <?php endforeach; ?>
          <?php endif; ?>
          
          <div class="p-2 text-center border-top bg-light rounded-bottom">
              <small class="text-muted" style="font-size: 0.7rem;">Showing last 7 notifications</small>
          </div>
        </div>
      </div>

      <!-- Profile Dropdown -->
      <div class="dropdown">
        <button class="btn btn-light rounded-pill px-3 fw-bold d-flex align-items-center gap-2 border" type="button" data-bs-toggle="dropdown">
            <div class="bg-primary text-white rounded-circle d-flex align-items-center justify-content-center" style="width: 28px; height: 28px; font-size: 14px;">
                <?= strtoupper(substr($_SESSION['user_name'], 0, 1)) ?>
            </div>
            <span class="d-none d-md-block"><?= htmlspecialchars(explode(' ', $_SESSION['user_name'])[0]) ?></span>
            <i class="fas fa-chevron-down small text-muted ms-1"></i>
        </button>
        <ul class="dropdown-menu dropdown-menu-end shadow border-0 mt-2 rounded-3 overflow-hidden">
            <li><a class="dropdown-item py-2" href="#" data-bs-toggle="modal" data-bs-target="#profileModal"><i class="fas fa-user-cog me-2 text-muted"></i> Edit Profile</a></li>
            <li><hr class="dropdown-divider my-0"></li>
            <li><a class="dropdown-item py-2 text-danger" href="../logout.php"><i class="fas fa-sign-out-alt me-2"></i> Logout</a></li>
        </ul>
      </div>
    </div>
  </div>
</nav>

<div class="container py-4">
  
  <div class="row align-items-end mb-5">
      <div class="col-md-8">
        <h6 class="text-primary fw-bold text-uppercase mb-1" style="letter-spacing: 1px; font-size: 0.75rem;">Dashboard</h6>
        <h2 class="fw-bold mb-1">Hello, <?= htmlspecialchars(explode(' ', $_SESSION['user_name'])[0]) ?>! 👋</h2>
        <p class="text-muted mb-0">Here is your financial overview for today.</p>
      </div>
      <div class="col-md-4 text-md-end mt-3 mt-md-0">
        <?php if($activeLoansCount > 0): ?>
            <a href="pay_loan.php" class="btn btn-dark shadow-sm"><i class="fas fa-paper-plane me-2"></i>Pay Loan</a>
        <?php endif; ?>
        <a href="apply_loans.php" class="btn btn-primary shadow-sm"><i class="fas fa-plus me-2"></i>Apply New</a>
      </div>
  </div>

  <?php if($msg_text): ?>
    <div class="alert alert-<?=$msg_type?> alert-dismissible fade show shadow-sm border-0 mb-4 rounded-3">
        <div class="d-flex align-items-center">
            <i class="fas fa-<?= $msg_type == 'success' ? 'check-circle' : 'exclamation-circle' ?> me-2 fs-5"></i>
            <div><?=$msg_text?></div>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
  <?php endif; ?>

  <!-- KPI GRID -->
  <div class="row g-4 mb-5">
    <!-- ... (KPI CARDS REMAIN SAME AS BEFORE) ... -->
    <div class="col-xl-3 col-md-6">
        <div class="kpi-card">
            <div class="d-flex align-items-center gap-3 mb-3">
                <div class="bg-soft-primary rounded-3 p-3"><i class="fas fa-file-invoice-dollar fs-4"></i></div>
                <div class="text-muted fw-bold small">OUTSTANDING</div>
            </div>
            <div class="kpi-value">₱<?=number_format($totalOutstanding,2)?></div>
        </div>
    </div>
    <div class="col-xl-3 col-md-6">
        <div class="kpi-card">
             <div class="d-flex align-items-center gap-3 mb-3">
                <div class="bg-soft-warning rounded-3 p-3"><i class="fas fa-calendar-alt fs-4"></i></div>
                <div class="text-muted fw-bold small">NEXT DUE</div>
            </div>
            <div class="kpi-value h4 mb-0"><?= $nextDueDateDisplay ?></div>
        </div>
    </div>
    <div class="col-xl-3 col-md-6">
        <div class="kpi-card">
            <div class="d-flex align-items-center gap-3 mb-3">
                <div class="bg-soft-success rounded-3 p-3"><i class="fas fa-check-circle fs-4"></i></div>
                <div class="text-muted fw-bold small">ACTIVE LOANS</div>
            </div>
            <div class="kpi-value"><?=$activeLoansCount?></div>
        </div>
    </div>
    <div class="col-xl-3 col-md-6">
        <div class="kpi-card">
             <div class="d-flex align-items-center gap-3 mb-3">
                <div class="bg-light rounded-3 p-3 text-secondary"><i class="fas fa-history fs-4"></i></div>
                <div class="text-muted fw-bold small">TOTAL BORROWED</div>
            </div>
            <div class="kpi-value h4 mb-0">₱<?=number_format($totalBorrowed,2)?></div>
        </div>
    </div>
  </div>

  <!-- LOANS SECTION -->
  <div class="d-flex align-items-center justify-content-between mb-4">
    <h5 class="fw-bold m-0">Active Loans & History</h5>
    <?php if($loans): ?>
        <span class="badge bg-light text-dark border"><?= count($loans) ?> Total</span>
    <?php endif; ?>
  </div>
  
  <?php if(!$loans): ?>
    <div class="text-center py-5 bg-white rounded-4 border shadow-sm">
        <div class="mb-3 opacity-25 text-primary"><i class="fas fa-folder-open fa-4x"></i></div>
        <h6 class="fw-bold">No Loans Found</h6>
        <p class="text-muted small mb-3">You haven't applied for any loans yet.</p>
        <a href="apply_loans.php" class="btn btn-sm btn-outline-primary">Apply Now</a>
    </div>
  <?php else: ?>
    <div class="row">
    <?php foreach($loans as $loan): 
        $percent = 0;
        if($loan['amount'] > 0) {
            $total_payable = $loan['amount'] + ($loan['amount'] * $loan['interest_rate']/100);
            $percent = min(100, ($loan['total_paid_so_far'] / $total_payable) * 100);
        }
    ?>
      <div class="col-md-6 col-lg-6">
        <div class="loan-card">
          <div class="loan-header">
             <div class="d-flex align-items-center gap-3">
                <div class="bg-white border rounded-circle d-flex align-items-center justify-content-center shadow-sm" style="width:45px; height:45px;"><i class="fas fa-receipt text-primary"></i></div>
                <div>
                    <h6 class="mb-0 fw-bold text-dark"><?=htmlspecialchars($loan['loan_id'])?></h6>
                    <small class="text-muted"><?=htmlspecialchars($loan['loan_type'])?></small>
                </div>
             </div>
             <span class="badge bg-<?= $loan['status']=='Approved'?'primary':($loan['status']=='Completed'?'success':($loan['status']=='Rejected'?'danger':'warning')) ?> px-3 py-2 rounded-pill"><?=$loan['status']?></span>
          </div>

          <div class="loan-body">
            <div class="row g-4">
                <div class="col-6 detail-item"><small>Principal Amount</small><p>₱<?=number_format($loan['amount'],2)?></p></div>
                <div class="col-6 detail-item"><small>Paid So Far</small><p class="text-success">₱<?=number_format($loan['total_paid_so_far'],2)?></p></div>
                <div class="col-6 detail-item"><small>Term Length</small><p><?= $loan['term'] ?> Months</p></div>
                <div class="col-6 detail-item"><small>Interest Rate</small><p><?= $loan['interest_rate'] ?>%</p></div>
            </div>
            <div class="d-flex justify-content-between align-items-end mt-4 mb-1">
                <small class="text-muted fw-bold" style="font-size: 0.7rem;">REPAYMENT PROGRESS</small>
                <small class="fw-bold text-primary"><?= number_format($percent, 0) ?>%</small>
            </div>
            <div class="progress mb-4">
                <div class="progress-bar progress-bar-striped progress-bar-animated" role="progressbar" style="width: <?= $percent ?>%"></div>
            </div>
            <?php if($loan['status'] === 'Approved'): ?>
                <a href="pay_loan.php" class="btn btn-light w-100 fw-bold text-primary border shadow-sm py-2">Make a Payment <i class="fas fa-arrow-right ms-2 small"></i></a>
            <?php else: ?>
                 <button class="btn btn-light w-100 text-muted border py-2" disabled><?= $loan['status'] === 'Completed' ? 'Loan Fully Paid' : 'Action Unavailable' ?></button>
            <?php endif; ?>
          </div>
        </div>
      </div>
    <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>

<!-- PROFILE MODAL (Kept identical) -->
<div class="modal fade" id="profileModal">
  <div class="modal-dialog modal-dialog-centered">
    <form method="POST" class="modal-content">
      <div class="modal-body p-4">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h5 class="mb-0 fw-bold">Profile Settings</h5>
            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="text-center mb-4">
            <div class="profile-avatar mx-auto mb-3 d-flex align-items-center justify-content-center rounded-circle bg-primary text-white fw-bold fs-2 shadow" style="width:80px; height:80px;"><?= strtoupper(substr($user['name'], 0, 1)) ?></div>
            <h6 class="fw-bold mb-0"><?=$user['name']?></h6>
            <small class="text-muted"><?=$user['email']?></small>
        </div>
        <input type="hidden" name="update_profile" value="1">
        <div class="row g-3">
            <div class="col-12"><label class="form-label small text-muted fw-bold">FULL NAME</label><input type="text" name="name" class="form-control" value="<?=$user['name']?>" required></div>
            <div class="col-12"><label class="form-label small text-muted fw-bold">EMAIL ADDRESS</label><input type="email" name="email" class="form-control" value="<?=$user['email']?>" required></div>
            <div class="col-12"><label class="form-label small text-muted fw-bold">PHONE NUMBER</label><input type="text" name="phone" class="form-control" value="<?=$user['phone']?>" required></div>
            <div class="col-12"><label class="form-label small text-muted fw-bold">NEW PASSWORD</label><input type="password" name="password" class="form-control" placeholder="Leave blank to keep current"></div>
        </div>
        <div class="d-grid mt-4"><button class="btn btn-primary py-2 fw-bold shadow-sm">Save Changes</button></div>
      </div>
    </form>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
// THEME TOGGLE
const htmlEl = document.documentElement;
const themeBtn = document.getElementById("themeToggle");
const icon = themeBtn.querySelector('i');

if(localStorage.getItem("theme") === "dark"){
    htmlEl.setAttribute("data-bs-theme","dark");
    icon.classList.replace('fa-moon', 'fa-sun');
}

themeBtn.onclick = () => {
    const mode = htmlEl.getAttribute("data-bs-theme") === "dark" ? "light" : "dark";
    htmlEl.setAttribute("data-bs-theme", mode);
    if(mode === "dark") { icon.classList.replace('fa-moon', 'fa-sun'); } 
    else { icon.classList.replace('fa-sun', 'fa-moon'); }
    localStorage.setItem("theme", mode);
};

// NOTIFICATION PANEL
const bell = document.getElementById("notifBell");
const panel = document.getElementById("notifPanel");

bell.onclick = (e) => {
    e.stopPropagation();
    panel.style.display = panel.style.display === "block" ? "none" : "block";
};

window.onclick = function(e){
    if (!panel.contains(e.target)) {
        panel.style.display = "none";
    }
};
</script>
</body>
</html>