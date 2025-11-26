<?php
require_once '../db.php';
session_start();

// If already logged in as borrower, redirect
if (isset($_SESSION['user_id']) && $_SESSION['role'] === 'borrower') {
    header('Location: borrowerDashboard.php');
    exit;
}

$err = '';

// Handle login POST
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['login'])) {
    $email = strtolower(trim($_POST['email'] ?? ''));
    $password = $_POST['password'] ?? '';

    if ($email === '' || $password === '') {
        $err = "Enter email and password.";
    } else {
        $stmt = $pdo->prepare("SELECT * FROM users WHERE email = ?");
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password'])) {
            if ($user['role'] !== 'borrower') {
                $err = "Access denied. Only borrowers can login here.";
            } else {
                $_SESSION['user_id'] = $user['id'];
                $_SESSION['role'] = 'borrower';
                $_SESSION['user_name'] = $user['name'];
                header('Location: borrowerDashboard.php');
                exit;
            }
        } else {
            $err = "Invalid email or password.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en" data-bs-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Borrower Login | Loan Tracker</title>
    
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

    <style>
        :root {
            --primary: #dc2626;
            --primary-hover: #ef4444;
            --bg-light: #f3f4f6;
            --bg-dark: #121622;
            --card-light: rgba(255,255,255,0.95);
            --card-dark: rgba(30,40,59,0.95);
            --text-light: #111827;
            --text-dark: #e5e7eb;
            --transition: 0.4s ease-in-out;
        }

        body {
            font-family: 'Inter', sans-serif;
            margin: 0;
            min-height: 100vh;
            display: flex;
            justify-content: center;
            align-items: center;
            background: var(--bg-light);
            color: var(--text-light);
            transition: background var(--transition), color var(--transition);
            padding: 20px;
        }

        [data-bs-theme="dark"] body {
            background: var(--bg-dark);
            color: var(--text-dark);
        }

        /* Main Container */
        .login-container {
            display: flex;
            width: 100%;
            max-width: 1000px;
            background: var(--card-light);
            border-radius: 24px;
            overflow: hidden;
            box-shadow: 0 20px 50px rgba(0,0,0,0.1);
            min-height: 600px;
            transition: var(--transition);
        }

        [data-bs-theme="dark"] .login-container {
            background: var(--card-dark);
            box-shadow: 0 20px 50px rgba(0,0,0,0.3);
        }

        /* Left Panel */
        .left-panel {
            flex: 1;
            background: linear-gradient(135deg, #dc2626, #991b1b); /* Red gradient */
            padding: 40px;
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: center;
            text-align: center;
            color: white;
            position: relative;
            overflow: hidden;
        }

        .left-panel h1 {
            font-weight: 800;
            font-size: 3rem;
            margin-bottom: 1rem;
            z-index: 2;
        }

        .left-panel p {
            font-size: 1.1rem;
            opacity: 0.9;
            z-index: 2;
            max-width: 80%;
        }

        /* Right Panel */
        .right-panel {
            flex: 1;
            padding: 50px;
            display: flex;
            flex-direction: column;
            justify-content: center;
        }

        .login-header {
            margin-bottom: 30px;
            text-align: center;
        }

        .login-header h2 {
            font-weight: 700;
            color: var(--text-light);
            margin-bottom: 10px;
        }
        
        [data-bs-theme="dark"] .login-header h2 {
            color: var(--text-dark);
        }

        /* Form Controls */
        .input-group-text {
            background: transparent;
            border: 1px solid #e5e7eb;
            border-right: none;
            color: #6b7280;
        }
        
        .form-control {
            border: 1px solid #e5e7eb;
            border-left: none;
            padding: 12px;
        }

        .form-control:focus {
            box-shadow: none;
            border-color: var(--primary);
        }

        .input-group:focus-within .input-group-text {
            border-color: var(--primary);
            color: var(--primary);
        }

        [data-bs-theme="dark"] .input-group-text {
            border-color: #374151;
            color: #9ca3af;
        }
        [data-bs-theme="dark"] .form-control {
            background: rgba(0,0,0,0.2);
            border-color: #374151;
            color: white;
        }
        [data-bs-theme="dark"] .form-control:focus,
        [data-bs-theme="dark"] .input-group:focus-within .input-group-text {
            border-color: var(--primary);
        }

        /* Buttons */
        .btn-primary {
            background: var(--primary);
            border: none;
            padding: 12px;
            font-weight: 600;
            width: 100%;
            margin-top: 10px;
            border-radius: 10px;
        }

        .btn-primary:hover {
            background: var(--primary-hover);
        }

        .btn-outline-secondary {
            border-radius: 10px;
            padding: 10px;
            width: 100%;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            font-weight: 500;
            transition: 0.3s;
        }
        
        .btn-outline-secondary:hover {
            background: #f3f4f6;
            color: var(--primary);
            border-color: var(--primary);
        }
        
        [data-bs-theme="dark"] .btn-outline-secondary {
            color: #e5e7eb;
            border-color: #374151;
        }
        [data-bs-theme="dark"] .btn-outline-secondary:hover {
            background: rgba(255,255,255,0.05);
            color: var(--primary-hover);
            border-color: var(--primary-hover);
        }

        /* Floating Shapes Animation */
        .shape {
            position: absolute;
            border-radius: 50%;
            background: rgba(255,255,255,0.1);
            animation: float 10s infinite ease-in-out;
        }
        .s1 { width: 200px; height: 200px; top: -50px; right: -50px; }
        .s2 { width: 150px; height: 150px; bottom: 50px; left: -50px; animation-delay: -5s; }
        
        @keyframes float {
            0%, 100% { transform: translateY(0); }
            50% { transform: translateY(20px); }
        }

        /* Theme Toggle */
        #themeToggle {
            position: fixed;
            top: 20px;
            right: 20px;
            background: none;
            border: none;
            font-size: 1.5rem;
            color: var(--text-muted-light);
            cursor: pointer;
        }
        [data-bs-theme="dark"] #themeToggle { color: var(--text-muted-dark); }

        @media (max-width: 768px) {
            .login-container { flex-direction: column; min-height: auto; }
            .left-panel { padding: 40px 20px; }
            .right-panel { padding: 30px 20px; }
        }
    </style>
</head>
<body>

    <button id="themeToggle" title="Toggle Theme">🌙</button>

    <div class="login-container">
        <div class="left-panel">
            <div class="shape s1"></div>
            <div class="shape s2"></div>
            <h1>Welcome Back!</h1>
            <p>Manage your loans securely and efficiently. Track payments and stay on top of your finances.</p>
        </div>

        <div class="right-panel">
            <div class="login-header">
                <div class="mb-3 text-danger" style="font-size: 3rem;">
                    <i class="fas fa-hand-holding-dollar"></i>
                </div>
                <h2>Borrower Login</h2>
                <p class="text-muted small">Enter your credentials to access your dashboard</p>
            </div>

            <?php if ($err): ?>
                <div class="alert alert-danger text-center small py-2 rounded-3 border-0 bg-danger bg-opacity-10 text-danger">
                    <i class="fas fa-exclamation-circle me-2"></i><?= htmlspecialchars($err) ?>
                </div>
            <?php endif; ?>

            <form method="POST">
                <div class="mb-3">
                    <label class="form-label small fw-semibold text-muted">Email Address</label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="fas fa-envelope"></i></span>
                        <input type="email" name="email" class="form-control" placeholder="name@example.com" required>
                    </div>
                </div>

                <div class="mb-4">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <label class="form-label small fw-semibold text-muted mb-0">Password</label>
                        <a href="../recovery/forgotPassword.php" class="text-decoration-none small fw-bold text-danger">Forgot Password?</a>
                    </div>
                    <div class="input-group">
                        <span class="input-group-text"><i class="fas fa-lock"></i></span>
                        <input type="password" name="password" class="form-control" placeholder="Your password" required>
                    </div>
                </div>

                <button type="submit" name="login" class="btn btn-primary mb-3">
                    Secure Login
                </button>

                <div class="d-grid gap-2 mb-3">
                    <a href="../lender/lenderLogin.php" class="btn btn-outline-secondary text-decoration-none">
                        <i class="fas fa-briefcase"></i> Login as Lender
                    </a>
                </div>

                <div class="text-center mt-3 d-flex justify-content-between small">
                    <a href="../register.php" class="text-decoration-none text-danger fw-semibold">Create Account</a>
                    <a href="../admin/adminLogin.php" class="text-decoration-none text-muted">Admin Access</a>
                </div>
                
                <div class="text-center mt-3 pt-3 border-top border-secondary border-opacity-10">
                    <a href="../index.php" class="small text-muted text-decoration-none">
                        <i class="fas fa-arrow-left me-1"></i> Back to Home
                    </a>
                </div>
            </form>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        const htmlEl = document.documentElement;
        const toggleBtn = document.getElementById('themeToggle');
        
        // Initial Theme Check
        if (localStorage.getItem('theme') === 'dark') {
            htmlEl.setAttribute('data-bs-theme', 'dark');
            toggleBtn.textContent = '☀️';
        }

        // Toggle Listener
        toggleBtn.addEventListener('click', () => {
            const current = htmlEl.getAttribute('data-bs-theme');
            const newTheme = current === 'dark' ? 'light' : 'dark';
            htmlEl.setAttribute('data-bs-theme', newTheme);
            localStorage.setItem('theme', newTheme);
            toggleBtn.textContent = newTheme === 'dark' ? '☀️' : '🌙';
        });
    </script>
</body>
</html>