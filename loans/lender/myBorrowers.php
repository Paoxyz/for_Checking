<?php
session_start();
require_once "../db.php";

if (!isset($_SESSION['lender_id'])) {
    header("Location: lenderLogin.php");
    exit;
}

$lender_id = $_SESSION['lender_id'];
$lender_name = $_SESSION['lender_name'] ?? 'Lender';

// Fetch Borrowers linked to this lender
// Aggregates total borrowed and counts active loans per user
$sql = "
    SELECT 
        u.id, u.name, u.email, u.phone, u.created_at,
        COUNT(l.id) as total_loans_count,
        SUM(l.amount) as total_borrowed_amount,
        SUM(CASE WHEN l.status = 'Active' THEN 1 ELSE 0 END) as active_loans_count
    FROM users u
    JOIN loans l ON u.id = l.user_id
    WHERE l.lender_id = ?
    GROUP BY u.id
    ORDER BY u.name ASC
";

$stmt = $pdo->prepare($sql);
$stmt->execute([$lender_id]);
$borrowers = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en" data-bs-theme="light">
<head>
    <meta charset="UTF-8">
    <title>My Borrowers | LoanTracker</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    
    <!-- CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

    <style>
        :root {
            --primary: #ef4444; --primary-soft: rgba(239, 68, 68, 0.1);
            --secondary: #64748b;
            --bg-body: #f8fafc; --bg-card: #ffffff; --bg-sidebar: #ffffff;
            --text-main: #0f172a; --text-muted: #64748b;
            --border: #e2e8f0; --radius: 16px; --sidebar-w: 280px;
            --shadow-sm: 0 1px 2px 0 rgba(0, 0, 0, 0.05);
            --shadow-md: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06);
        }
        [data-bs-theme="dark"] {
            --bg-body: #0f172a; --bg-card: #1e293b; --bg-sidebar: #1e293b;
            --text-main: #f8fafc; --text-muted: #94a3b8; --border: #334155;
        }
        body { font-family: 'Plus Jakarta Sans', sans-serif; background: var(--bg-body); color: var(--text-main); display: flex; min-height: 100vh; }
        
        /* Layout & Sidebar (Consistent with Dashboard) */
        .sidebar { width: var(--sidebar-w); background: var(--bg-sidebar); border-right: 1px solid var(--border); position: fixed; top:0; bottom:0; left:0; z-index: 100; padding: 24px; display: flex; flex-direction: column; transition: transform 0.3s ease; }
        .main-content { flex: 1; margin-left: var(--sidebar-w); padding: 32px; width: 100%; }
        
        .sidebar-brand { display: flex; align-items: center; gap: 12px; font-size: 1.25rem; font-weight: 800; color: var(--primary); margin-bottom: 40px; padding: 0 12px; }
        .nav-link { padding: 12px; color: var(--text-muted); font-weight: 600; border-radius: 12px; margin-bottom: 4px; display: flex; align-items: center; gap: 12px; transition: 0.2s; }
        .nav-link:hover { background: var(--bg-body); color: var(--primary); }
        .nav-link.active { background: linear-gradient(135deg, var(--primary), #dc2626); color: white; box-shadow: 0 4px 6px -1px rgba(239, 68, 68, 0.2); }
        .nav-label { font-size: 0.7rem; font-weight: 700; text-transform: uppercase; color: var(--text-muted); margin-bottom: 12px; padding: 0 12px; }

        /* Topbar */
        .topbar { display: flex; justify-content: space-between; align-items: center; margin-bottom: 32px; }
        .user-profile { display: flex; align-items: center; gap: 12px; background: var(--bg-card); padding: 8px 16px; border-radius: 50px; border: 1px solid var(--border); }
        .avatar { width: 36px; height: 36px; border-radius: 50%; background: var(--primary); color: white; display: flex; align-items: center; justify-content: center; font-weight: 700; }

        /* Borrower Card */
        .borrower-card {
            background: var(--bg-card); border: 1px solid var(--border); border-radius: var(--radius);
            padding: 24px; box-shadow: var(--shadow-sm); transition: all 0.2s;
            display: flex; flex-direction: column; height: 100%;
        }
        .borrower-card:hover { transform: translateY(-4px); box-shadow: var(--shadow-md); border-color: var(--primary); }

        .profile-section { text-align: center; margin-bottom: 20px; }
        .profile-img { 
            width: 80px; height: 80px; border-radius: 50%; background: linear-gradient(135deg, #e2e8f0, #cbd5e1); 
            display: flex; align-items: center; justify-content: center; font-size: 2rem; color: #64748b; font-weight: 800;
            margin: 0 auto 12px; border: 4px solid var(--bg-body); box-shadow: var(--shadow-sm);
        }
        
        .stats-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; margin-bottom: 20px; background: var(--bg-body); padding: 12px; border-radius: 12px; }
        .stat-item { text-align: center; }
        .stat-label { font-size: 0.65rem; text-transform: uppercase; font-weight: 700; color: var(--text-muted); display: block; }
        .stat-value { font-weight: 800; color: var(--text-main); font-size: 0.95rem; }

        .status-badge { 
            display: inline-flex; align-items: center; gap: 6px; padding: 4px 12px; border-radius: 50px; 
            font-size: 0.75rem; font-weight: 700; margin-bottom: 16px;
        }
        .status-active { background: rgba(16, 185, 129, 0.1); color: #10b981; }
        .status-inactive { background: rgba(100, 116, 139, 0.1); color: #64748b; }
        .dot { width: 6px; height: 6px; border-radius: 50%; background: currentColor; }

        .action-btn { flex: 1; font-size: 0.85rem; font-weight: 600; border-radius: 8px; }

        @media (max-width: 992px) {
            .sidebar { transform: translateX(-100%); }
            .sidebar.active { transform: translateX(0); }
            .main-content { margin-left: 0; padding: 20px; }
        }
    </style>
</head>
<body>

    <!-- Sidebar -->
    <aside class="sidebar" id="sidebar">
        <div class="sidebar-brand">
            <i class="fas fa-wallet fa-lg"></i> <span>LoanTracker</span>
        </div>
        <div class="nav-label">MAIN MENU</div>
        <nav class="nav flex-column mb-4">
            <a href="lenderDashboard.php" class="nav-link"><i class="fas fa-th-large"></i> Dashboard</a>
            <a href="lenderLoans.php" class="nav-link"><i class="fas fa-folder-open"></i> Portfolio</a>
            <a href="myBorrowers.php" class="nav-link active"><i class="fas fa-users"></i> Borrowers</a>
        </nav>
        <div class="nav-label">ANALYTICS</div>
        <nav class="nav flex-column flex-grow-1">
            <a href="lenderReports.php" class="nav-link"><i class="fas fa-chart-line"></i> Reports</a>
            <a href="lenderSettings.php" class="nav-link"><i class="fas fa-cog"></i> Settings</a>
        </nav>
        <div class="mt-auto">
            <a href="../logout.php" class="nav-link text-danger"><i class="fas fa-sign-out-alt"></i> Sign Out</a>
        </div>
    </aside>

    <!-- Main Content -->
    <main class="main-content">
        <!-- Topbar -->
        <div class="topbar">
            <div>
                <h3 class="fw-bold mb-1">Client Directory</h3>
                <p class="text-muted mb-0">Manage your relationships and view client history.</p>
            </div>
            <div class="d-flex gap-3 align-items-center">
                 <button class="btn btn-light border rounded-circle" id="themeToggle" style="width:40px;height:40px;"><i class="fas fa-moon text-muted"></i></button>
                 <button class="btn btn-primary d-lg-none" onclick="document.getElementById('sidebar').classList.toggle('active')"><i class="fas fa-bars"></i></button>
                 <div class="user-profile d-none d-md-flex">
                    <div class="text-end">
                        <div class="fw-bold text-sm"><?= htmlspecialchars($lender_name) ?></div>
                        <div class="text-muted text-xs">Lender</div>
                    </div>
                    <div class="avatar"><?= strtoupper(substr($lender_name, 0, 1)) ?></div>
                 </div>
            </div>
        </div>

        <!-- Borrower Grid -->
        <div class="row g-4">
            <?php if (count($borrowers) > 0): ?>
                <?php foreach ($borrowers as $b): ?>
                <div class="col-md-6 col-xl-3">
                    <div class="borrower-card">
                        <div class="profile-section">
                            <div class="profile-img">
                                <?= strtoupper(substr($b['name'], 0, 1)) ?>
                            </div>
                            <h6 class="fw-bold mb-1 text-truncate"><?= htmlspecialchars($b['name']) ?></h6>
                            <div class="text-xs text-muted mb-3 text-truncate"><?= htmlspecialchars($b['email']) ?></div>
                            
                            <?php if ($b['active_loans_count'] > 0): ?>
                                <span class="status-badge status-active"><span class="dot"></span> Active Client</span>
                            <?php else: ?>
                                <span class="status-badge status-inactive"><span class="dot"></span> Inactive</span>
                            <?php endif; ?>
                        </div>

                        <div class="stats-grid">
                            <div class="stat-item border-end border-secondary border-opacity-10">
                                <span class="stat-label">Total Loans</span>
                                <span class="stat-value"><?= $b['total_loans_count'] ?></span>
                            </div>
                            <div class="stat-item">
                                <span class="stat-label">Volume</span>
                                <span class="stat-value text-primary">₱<?= number_format($b['total_borrowed_amount']/1000, 1) ?>k</span>
                            </div>
                        </div>

                        <div class="d-flex gap-2 mt-auto">
                            <a href="mailto:<?= htmlspecialchars($b['email']) ?>" class="btn btn-light border action-btn" title="Email"><i class="fas fa-envelope"></i></a>
                            <?php if(!empty($b['phone'])): ?>
                                <a href="tel:<?= htmlspecialchars($b['phone']) ?>" class="btn btn-light border action-btn" title="Call"><i class="fas fa-phone"></i></a>
                            <?php endif; ?>
                            <!-- Filter loans by this borrower ID could be a future enhancement -->
                            <a href="lenderLoans.php?status=All" class="btn btn-light border action-btn text-primary" title="View History"><i class="fas fa-history"></i></a>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="col-12">
                    <div class="text-center py-5">
                        <div class="bg-light rounded-circle d-inline-flex align-items-center justify-content-center mb-3" style="width: 80px; height: 80px;">
                            <i class="fas fa-users-slash fs-2 text-muted opacity-50"></i>
                        </div>
                        <h5 class="fw-bold">No Borrowers Yet</h5>
                        <p class="text-muted small">Once you fund a loan, your borrowers will appear here.</p>
                    </div>
                </div>
            <?php endif; ?>
        </div>

    </main>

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