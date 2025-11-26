<?php
session_start();
$role = $_SESSION['role'] ?? '';

if (!empty($_SESSION['user_id'])) {
    if ($role === 'admin') {
        header('Location: admin/verify_users.php');
    } elseif ($role === 'borrower') {
        header('Location: borrower/borrowerDashboard.php');
    } else {
        session_unset();
        header('Location: index.php');
    }
    exit;
}
?>
<!doctype html>
<html lang="en" data-bs-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Loan Application & Payment Tracker</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <!-- FontAwesome for icons in the new sections -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

    <style>
        :root {
            --primary: #dc2626;
            --primary-hover: #ef4444;
            --bg-light: #f9fafb;
            --bg-dark: #121622;
            --card-light: rgba(255,255,255,0.85);
            --card-dark: rgba(30,40,59,0.85);
            --text-light: #111827;
            --text-dark: #e5e7eb;
            --text-muted-light: #6b7280;
            --text-muted-dark: #9ca3af;
            --transition: 0.4s ease-in-out;
        }

        * {
            transition: background var(--transition), color var(--transition), transform var(--transition);
        }

        body {
            font-family: 'Inter', sans-serif;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            background: var(--bg-light);
            color: var(--text-light);
            scroll-behavior: smooth;
        }

        /* Navbar */
        .navbar {
            background-color: var(--card-light);
            box-shadow: 0 4px 25px rgba(0,0,0,0.05);
            backdrop-filter: blur(10px);
        }

        html[data-bs-theme="dark"] .navbar {
            background-color: var(--card-dark);
        }

        .navbar-brand .logo {
            width: 48px;
            height: 48px;
            border-radius: 12px;
            background: linear-gradient(135deg, var(--primary), var(--primary-hover));
            display: flex;
            align-items: center;
            justify-content: center;
            color: #fff;
            font-weight: 700;
            font-size: 20px;
            transition: transform var(--transition);
        }

        .navbar-brand .logo:hover {
            transform: rotate(10deg);
        }

        /* Buttons */
        .btn-primary {
            background: var(--primary);
            border: none;
            padding: 10px 24px;
            font-weight: 500;
        }

        .btn-primary:hover {
            background: var(--primary-hover);
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(220, 38, 38, 0.3);
        }

        .btn-outline-primary {
            color: var(--primary);
            border-color: var(--primary);
            padding: 10px 24px;
            font-weight: 500;
        }

        .btn-outline-primary:hover {
            background: var(--primary);
            color: #fff;
            transform: translateY(-2px);
        }

        /* Hero Section */
        .hero-section {
            padding: 120px 20px 80px; /* Added top padding for fixed navbar */
            background: linear-gradient(180deg, #fff, #f0f4f8);
            position: relative;
            overflow: hidden;
        }

        html[data-bs-theme="dark"] .hero-section {
            background: linear-gradient(180deg, #121622, #1e293b);
        }

        .hero-title {
            font-weight: 800;
            font-size: 3rem;
            line-height: 1.2;
            margin-bottom: 1.5rem;
        }

        .hero-text {
            color: var(--text-muted-light);
            font-size: 1.15rem;
            margin-bottom: 40px;
            max-width: 600px;
        }

        html[data-bs-theme="dark"] .hero-text {
            color: var(--text-muted-dark);
        }

        /* Cards */
        .card-custom {
            border: none;
            border-radius: 20px;
            padding: 30px;
            background: var(--card-light);
            backdrop-filter: blur(15px);
            box-shadow: 0 10px 30px rgba(0,0,0,0.05);
            height: 100%;
        }

        html[data-bs-theme="dark"] .card-custom {
            background: var(--card-dark);
            box-shadow: 0 10px 30px rgba(0,0,0,0.3);
        }

        /* Feature Tags */
        .feature-tag {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            border-radius: 10px;
            padding: 8px 16px;
            border: 1px solid rgba(220,38,38,0.2);
            color: #111827;
            font-weight: 600;
            font-size: 0.9rem;
            background: rgba(255,255,255,0.5);
        }

        html[data-bs-theme="dark"] .feature-tag {
            color: #e5e7eb;
            border-color: rgba(220,38,38,0.4);
            background: rgba(30,40,59,0.5);
        }

        /* New Sections General */
        .section-padding {
            padding: 100px 0;
        }

        .section-title {
            font-weight: 700;
            margin-bottom: 1rem;
            color: var(--text-light);
        }
        html[data-bs-theme="dark"] .section-title {
            color: var(--text-dark);
        }

        .section-subtitle {
            color: var(--text-muted-light);
            margin-bottom: 3rem;
            max-width: 600px;
            margin-left: auto;
            margin-right: auto;
        }
        html[data-bs-theme="dark"] .section-subtitle {
            color: var(--text-muted-dark);
        }

        /* Process Steps */
        .step-card {
            text-align: center;
            position: relative;
        }
        .step-icon {
            width: 70px;
            height: 70px;
            border-radius: 50%;
            background: rgba(220, 38, 38, 0.1);
            color: var(--primary);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 28px;
            margin: 0 auto 20px;
        }
        
        /* Footer */
        .footer {
            background-color: var(--card-light);
            text-align: center;
            color: var(--text-muted-light);
            font-size: 14px;
            padding: 40px 20px;
            margin-top: auto;
            border-top: 1px solid rgba(0,0,0,0.05);
        }

        html[data-bs-theme="dark"] .footer {
            background-color: var(--card-dark);
            color: var(--text-muted-dark);
            border-top: 1px solid rgba(255,255,255,0.05);
        }

        /* Theme Toggle */
        #themeToggle {
            border: none;
            background: transparent;
            font-size: 22px;
            cursor: pointer;
            color: var(--text-muted-light);
            padding: 0 15px;
        }

        #themeToggle:hover {
            color: var(--primary);
        }

        html[data-bs-theme="dark"] #themeToggle {
            color: var(--text-muted-dark);
        }

        /* Background Shapes */
        .floating-shape {
            position: absolute;
            border-radius: 50%;
            opacity: 0.15;
            animation: float 8s ease-in-out infinite;
            z-index: 0;
        }

        .floating-shape.shape1 {
            width: 300px;
            height: 300px;
            top: -100px;
            left: -50px;
            background: var(--primary);
            filter: blur(80px);
        }

        .floating-shape.shape2 {
            width: 400px;
            height: 400px;
            bottom: 10%;
            right: -100px;
            background: #3b82f6;
            filter: blur(90px);
            opacity: 0.1;
        }

        @keyframes float {
            0%, 100% { transform: translateY(0); }
            50% { transform: translateY(-20px); }
        }
    </style>
</head>

<body>
    <!-- Navbar -->
    <nav class="navbar navbar-expand-lg sticky-top" id="mainNavbar">
        <div class="container">
            <a class="navbar-brand gap-3 d-flex align-items-center" href="index.php">
                <div class="logo">LT</div>
                <div class="d-flex flex-column justify-content-center" style="line-height: 1.2;">
                    <div class="fw-bold fs-6">Loan Tracker</div>
                    <small class="text-muted" style="font-size: 0.75rem;">Application Portal</small>
                </div>
            </a>

            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarContent">
                <span class="navbar-toggler-icon"></span>
            </button>

            <div class="collapse navbar-collapse" id="navbarContent">
                <ul class="navbar-nav mx-auto mb-2 mb-lg-0">
                    <li class="nav-item">
                        <a class="nav-link" href="#how-it-works">How it Works</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="#features">Features</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="#faq">FAQ</a>
                    </li>
                </ul>

                <div class="d-flex align-items-center gap-2 flex-wrap mt-2 mt-lg-0">
                    <button id="themeToggle" title="Toggle Dark Mode">🌙</button>
                    <div class="vr d-none d-lg-block mx-2"></div>
                    <a href="borrower/borrowerLogin.php" class="btn btn-outline-primary btn-sm">Log In</a>
                    <a href="register.php" class="btn btn-primary btn-sm">Register</a>
                </div>
            </div>
        </div>
    </nav>

    <!-- Hero Section -->
    <section class="hero-section position-relative d-flex align-items-center">
        <div class="floating-shape shape1"></div>
        <div class="floating-shape shape2"></div>

        <div class="container position-relative" style="z-index: 1;">
            <div class="row g-5 align-items-center">
                <div class="col-lg-6">
                    <span class="badge bg-danger bg-opacity-10 text-danger mb-3 px-3 py-2 rounded-pill">
                        <i class="fas fa-shield-alt me-2"></i>Secure & Admin Verified
                    </span>
                    <h1 class="hero-title">Simplifying Loan Applications for Everyone.</h1>
                    <p class="hero-text">
                        A seamless platform to register, verify your identity, and track your loan payments. Fast, transparent, and secure.
                    </p>

                    <div class="d-flex flex-wrap gap-3 mb-5">
                        <a href="register.php" class="btn btn-primary btn-lg px-5">Start Application</a>
                        <a href="#how-it-works" class="btn btn-outline-primary btn-lg">Learn More</a>
                    </div>

                    <div class="d-flex flex-wrap gap-2">
                        <div class="feature-tag"><i class="fas fa-lock text-danger"></i> SSL Secure</div>
                        <div class="feature-tag"><i class="fas fa-clock text-danger"></i> Fast Approval</div>
                        <div class="feature-tag"><i class="fas fa-paper-plane text-danger"></i> Easy Upload</div>
                    </div>
                </div>

                <div class="col-lg-6">
                    <div class="card card-custom p-4 position-relative">
                        <div class="d-flex justify-content-between align-items-center mb-4">
                            <h5 class="fw-bold mb-0">Application Preview</h5>
                            <span class="badge bg-success">Live System</span>
                        </div>

                        <div class="vstack gap-3">
                            <div class="p-3 rounded bg-body-tertiary border">
                                <div class="d-flex align-items-center gap-3">
                                    <div class="bg-primary bg-opacity-10 p-2 rounded text-primary">
                                        <i class="fas fa-id-card fa-lg"></i>
                                    </div>
                                    <div>
                                        <div class="small fw-bold">Identity Verification</div>
                                        <div class="small text-muted">Upload Gov ID & Selfie</div>
                                    </div>
                                    <div class="ms-auto">
                                        <i class="fas fa-check-circle text-success"></i>
                                    </div>
                                </div>
                            </div>

                            <div class="p-3 rounded bg-body-tertiary border">
                                <div class="d-flex align-items-center gap-3">
                                    <div class="bg-warning bg-opacity-10 p-2 rounded text-warning">
                                        <i class="fas fa-file-invoice-dollar fa-lg"></i>
                                    </div>
                                    <div>
                                        <div class="small fw-bold">Income Proof</div>
                                        <div class="small text-muted">Payslip or Bank Statement</div>
                                    </div>
                                    <div class="ms-auto">
                                        <i class="fas fa-circle text-muted" style="font-size: 0.8rem;"></i>
                                    </div>
                                </div>
                            </div>

                            <div class="p-3 rounded bg-body-tertiary border">
                                <div class="d-flex align-items-center gap-3">
                                    <div class="bg-info bg-opacity-10 p-2 rounded text-info">
                                        <i class="fas fa-user-check fa-lg"></i>
                                    </div>
                                    <div>
                                        <div class="small fw-bold">Admin Review</div>
                                        <div class="small text-muted">Wait for approval notification</div>
                                    </div>
                                    <div class="ms-auto">
                                        <i class="fas fa-lock text-muted"></i>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <div class="mt-4 pt-3 border-top text-center">
                            <small class="text-muted">Join 500+ verified borrowers today</small>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- How It Works Section -->
    <section id="how-it-works" class="section-padding">
        <div class="container">
            <div class="text-center mb-5">
                <h2 class="section-title">How It Works</h2>
                <p class="section-subtitle">Get your loan approved in 4 simple steps. Our process is designed to be quick and hassle-free.</p>
            </div>

            <div class="row g-4">
                <div class="col-md-3 col-sm-6">
                    <div class="card card-custom h-100 step-card">
                        <div class="step-icon"><i class="fas fa-user-plus"></i></div>
                        <h5>1. Register</h5>
                        <p class="small text-muted">Create an account using your email and personal details.</p>
                    </div>
                </div>
                <div class="col-md-3 col-sm-6">
                    <div class="card card-custom h-100 step-card">
                        <div class="step-icon"><i class="fas fa-cloud-upload-alt"></i></div>
                        <h5>2. Upload Docs</h5>
                        <p class="small text-muted">Submit your valid Government ID and proof of income.</p>
                    </div>
                </div>
                <div class="col-md-3 col-sm-6">
                    <div class="card card-custom h-100 step-card">
                        <div class="step-icon"><i class="fas fa-glasses"></i></div>
                        <h5>3. Verification</h5>
                        <p class="small text-muted">Our admin team reviews your profile for authenticity.</p>
                    </div>
                </div>
                <div class="col-md-3 col-sm-6">
                    <div class="card card-custom h-100 step-card">
                        <div class="step-icon"><i class="fas fa-wallet"></i></div>
                        <h5>4. Approval</h5>
                        <p class="small text-muted">Once approved, you can apply for loans instantly.</p>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Features Section -->
    <section id="features" class="section-padding" style="background: rgba(0,0,0,0.02);">
        <div class="container">
            <div class="text-center mb-5">
                <h2 class="section-title">Why Choose Us?</h2>
                <p class="section-subtitle">We provide a reliable platform for managing your financial needs.</p>
            </div>

            <div class="row g-4">
                <div class="col-lg-4 col-md-6">
                    <div class="card card-custom h-100">
                        <i class="fas fa-shield-alt text-primary fs-2 mb-3"></i>
                        <h5>Secure Data</h5>
                        <p class="text-muted small">Your documents and personal information are encrypted and stored securely. Only authorized admins have access.</p>
                    </div>
                </div>
                <div class="col-lg-4 col-md-6">
                    <div class="card card-custom h-100">
                        <i class="fas fa-tachometer-alt text-primary fs-2 mb-3"></i>
                        <h5>Real-time Tracking</h5>
                        <p class="text-muted small">Monitor your active loans, remaining balances, and payment history in real-time from your dashboard.</p>
                    </div>
                </div>
                <div class="col-lg-4 col-md-6">
                    <div class="card card-custom h-100">
                        <i class="fas fa-mobile-alt text-primary fs-2 mb-3"></i>
                        <h5>Mobile Friendly</h5>
                        <p class="text-muted small">Access your account from any device. Our responsive design ensures a smooth experience on phone or desktop.</p>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- FAQ Section -->
    <section id="faq" class="section-padding">
        <div class="container">
            <div class="row justify-content-center">
                <div class="col-lg-8">
                    <div class="text-center mb-5">
                        <h2 class="section-title">Frequently Asked Questions</h2>
                    </div>

                    <div class="accordion" id="faqAccordion">
                        <!-- Item 1 -->
                        <div class="accordion-item border-0 mb-3 shadow-sm rounded overflow-hidden">
                            <h2 class="accordion-header">
                                <button class="accordion-button collapsed fw-semibold" type="button" data-bs-toggle="collapse" data-bs-target="#faq1">
                                    What documents do I need to apply?
                                </button>
                            </h2>
                            <div id="faq1" class="accordion-collapse collapse" data-bs-parent="#faqAccordion">
                                <div class="accordion-body text-muted">
                                    You typically need one valid government-issued ID (Driver's License, Passport, National ID) and a proof of income (Payslip or Bank Statement).
                                </div>
                            </div>
                        </div>
                        <!-- Item 2 -->
                        <div class="accordion-item border-0 mb-3 shadow-sm rounded overflow-hidden">
                            <h2 class="accordion-header">
                                <button class="accordion-button collapsed fw-semibold" type="button" data-bs-toggle="collapse" data-bs-target="#faq2">
                                    How long does verification take?
                                </button>
                            </h2>
                            <div id="faq2" class="accordion-collapse collapse" data-bs-parent="#faqAccordion">
                                <div class="accordion-body text-muted">
                                    Verification is handled manually by our admin team to ensure security. It usually takes between 24 to 48 hours.
                                </div>
                            </div>
                        </div>
                        <!-- Item 3 -->
                        <div class="accordion-item border-0 mb-3 shadow-sm rounded overflow-hidden">
                            <h2 class="accordion-header">
                                <button class="accordion-button collapsed fw-semibold" type="button" data-bs-toggle="collapse" data-bs-target="#faq3">
                                    Can I apply if I am unemployed?
                                </button>
                            </h2>
                            <div id="faq3" class="accordion-collapse collapse" data-bs-parent="#faqAccordion">
                                <div class="accordion-body text-muted">
                                    Currently, we require proof of income to ensure borrowers have the capacity to repay loans.
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Footer -->
    <footer class="footer">
        <div class="container">
            <div class="row gy-4 align-items-center">
                <div class="col-md-4 text-md-start">
                    <div class="fw-bold fs-5 mb-1 text-body">Loan Tracker</div>
                    <small>Secure Institutional Loan Workflows.</small>
                </div>
                <div class="col-md-4">
                    <div class="d-flex justify-content-center gap-3">
                        <a href="#" class="text-muted"><i class="fab fa-facebook"></i></a>
                        <a href="#" class="text-muted"><i class="fab fa-twitter"></i></a>
                        <a href="#" class="text-muted"><i class="fab fa-linkedin"></i></a>
                    </div>
                </div>
                <div class="col-md-4 text-md-end">
                    <small>&copy; <?php echo date('Y'); ?> All Rights Reserved.</small>
                </div>
            </div>
        </div>
    </footer>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

    <script>
        const htmlEl = document.documentElement;
        const toggleBtn = document.getElementById('themeToggle');
        const savedTheme = localStorage.getItem('theme');

        if (savedTheme === 'dark') {
            htmlEl.setAttribute('data-bs-theme', 'dark');
            toggleBtn.textContent = '☀️';
        }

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