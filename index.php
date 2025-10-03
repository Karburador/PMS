<?php
/**
 * PMS(lease) - Property Management System Landing Page
 * Professional landing page showcasing system features
 */

require_once __DIR__ . '/config/config.php';

$pageTitle = 'PMS(Lease) - Property Management System';
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $pageTitle; ?></title>
    
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Bootstrap Icons -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css" rel="stylesheet">
    <!-- Custom CSS -->
    <style>
        :root {
            --primary-color: #2e59d9;
            --secondary-color: #6c757d;
            --success-color: #28a745;
            --info-color: #17a2b8;
            --warning-color: #ffc107;
            --danger-color: #dc3545;
            --light-color: #f8f9fa;
            --dark-color: #343a40;
        }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            line-height: 1.6;
        }

        /* Hero Section */
        .hero-section {
            background: linear-gradient(135deg, var(--primary-color) 0%, #1e3a8a 100%);
            color: white;
            padding: 100px 0;
            position: relative;
            overflow: hidden;
        }

        .hero-section::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: url('data:image/svg+xml,<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1000 100" fill="white" opacity="0.1"><polygon points="0,0 1000,100 1000,0"/></svg>');
            background-size: cover;
        }

        .hero-content {
            position: relative;
            z-index: 2;
        }

        .hero-title {
            font-size: 3.5rem;
            font-weight: 700;
            margin-bottom: 1.5rem;
            text-shadow: 2px 2px 4px rgba(0,0,0,0.3);
        }

        .hero-subtitle {
            font-size: 1.3rem;
            margin-bottom: 2rem;
            opacity: 0.9;
        }

        .hero-buttons {
            margin-top: 2rem;
        }

        .btn-hero {
            padding: 15px 30px;
            font-size: 1.1rem;
            font-weight: 600;
            border-radius: 50px;
            margin: 10px;
            transition: all 0.3s ease;
            text-transform: uppercase;
            letter-spacing: 1px;
        }

        .btn-hero:hover {
            transform: translateY(-3px);
            box-shadow: 0 10px 25px rgba(0,0,0,0.2);
        }

        /* Features Section */
        .features-section {
            padding: 80px 0;
            background-color: var(--light-color);
        }

        .section-title {
            font-size: 2.5rem;
            font-weight: 700;
            text-align: center;
            margin-bottom: 3rem;
            color: var(--dark-color);
        }

        .feature-card {
            background: white;
            border-radius: 15px;
            padding: 30px;
            margin-bottom: 30px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
            transition: all 0.3s ease;
            height: 100%;
            border: none;
        }

        .feature-card:hover {
            transform: translateY(-10px);
            box-shadow: 0 15px 30px rgba(0,0,0,0.15);
        }

        .feature-icon {
            width: 80px;
            height: 80px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 20px;
            font-size: 2rem;
            color: white;
        }

        .feature-icon.primary { background: linear-gradient(135deg, var(--primary-color), #1e3a8a); }
        .feature-icon.success { background: linear-gradient(135deg, var(--success-color), #1e7e34); }
        .feature-icon.info { background: linear-gradient(135deg, var(--info-color), #117a8b); }
        .feature-icon.warning { background: linear-gradient(135deg, var(--warning-color), #e0a800); }
        .feature-icon.danger { background: linear-gradient(135deg, var(--danger-color), #c82333); }
        .feature-icon.secondary { background: linear-gradient(135deg, var(--secondary-color), #545b62); }

        .feature-title {
            font-size: 1.5rem;
            font-weight: 600;
            margin-bottom: 15px;
            color: var(--dark-color);
        }

        .feature-description {
            color: var(--secondary-color);
            line-height: 1.6;
        }

        /* Carousel Section */
        .carousel-section {
            padding: 80px 0;
            background: white;
        }

        .carousel-item img {
            height: 500px;
            object-fit: cover;
            border-radius: 15px;
        }

        .carousel-caption {
            background: rgba(0,0,0,0.7);
            border-radius: 10px;
            padding: 20px;
            bottom: 30px;
            left: 50px;
            right: 50px;
        }

        .carousel-control-prev,
        .carousel-control-next {
            width: 50px;
            height: 50px;
            background: var(--primary-color);
            border-radius: 50%;
            top: 50%;
            transform: translateY(-50%);
        }

        .carousel-control-prev {
            left: 20px;
        }

        .carousel-control-next {
            right: 20px;
        }

        /* Stats Section */
        .stats-section {
            padding: 80px 0;
            background: linear-gradient(135deg, var(--dark-color) 0%, #495057 100%);
            color: white;
        }

        .stat-item {
            text-align: center;
            padding: 20px;
        }

        .stat-number {
            font-size: 3rem;
            font-weight: 700;
            color: var(--primary-color);
            margin-bottom: 10px;
        }

        .stat-label {
            font-size: 1.2rem;
            opacity: 0.9;
        }

        /* Benefits Section */
        .benefits-section {
            padding: 80px 0;
            background: var(--light-color);
        }

        .benefit-item {
            display: flex;
            align-items: center;
            margin-bottom: 30px;
            padding: 20px;
            background: white;
            border-radius: 10px;
            box-shadow: 0 3px 10px rgba(0,0,0,0.1);
        }

        .benefit-icon {
            width: 60px;
            height: 60px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-right: 20px;
            font-size: 1.5rem;
            color: white;
            background: var(--primary-color);
        }

        .benefit-content h5 {
            margin-bottom: 10px;
            color: var(--dark-color);
        }

        .benefit-content p {
            margin: 0;
            color: var(--secondary-color);
        }


        /* Footer */
        .footer {
            background: var(--dark-color);
            color: white;
            padding: 50px 0 20px;
        }

        .footer h5 {
            margin-bottom: 20px;
            color: var(--primary-color);
        }

        .footer a {
            color: #adb5bd;
            text-decoration: none;
            transition: color 0.3s ease;
        }

        .footer a:hover {
            color: white;
        }

        /* Responsive */
        @media (max-width: 768px) {
            .hero-title {
                font-size: 2.5rem;
            }
            
            .hero-subtitle {
                font-size: 1.1rem;
            }
            
            .section-title {
                font-size: 2rem;
            }
            
            .carousel-item img {
                height: 300px;
            }
            
            .carousel-caption {
                left: 20px;
                right: 20px;
                bottom: 20px;
            }
        }

        /* Animations */
        @keyframes fadeInUp {
            from {
                opacity: 0;
                transform: translateY(30px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .fade-in-up {
            animation: fadeInUp 0.8s ease-out;
        }

        /* Smooth scrolling */
        html {
            scroll-behavior: smooth;
        }
    </style>
</head>
<body>
    <!-- Navigation -->
    <nav class="navbar navbar-expand-lg navbar-dark bg-dark fixed-top">
        <div class="container">
            <a class="navbar-brand fw-bold" href="#">
                <i class="bi bi-building-fill me-2" style="font-size: 1.2em;"></i>PMS(Lease)
            </a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav ms-auto">
                    <li class="nav-item">
                        <a class="nav-link" href="#features">Features</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="#gallery">Gallery</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="#benefits">Benefits</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="#contact">Contact</a>
                    </li>
                    <li class="nav-item">
                        <a class="btn btn-primary ms-2" href="app/controllers/login.php">
                            <i class="bi bi-box-arrow-in-right me-1"></i>Login
                        </a>
                    </li>
                </ul>
            </div>
        </div>
    </nav>

    <!-- Hero Section -->
    <section class="hero-section">
        <div class="container">
            <div class="row align-items-center">
                <div class="col-lg-6 hero-content fade-in-up">
                    <h1 class="hero-title">PMS(Lease)</h1>
                    <p class="hero-subtitle">
                        The Complete Property Management Solution for Modern Real Estate Professionals
                    </p>
                    <p class="lead">
                        Streamline your property management operations with our comprehensive platform. 
                        From tenant management to financial tracking, we've got you covered.
                    </p>
                    <div class="hero-buttons">
                        <a href="app/controllers/login.php" class="btn btn-light btn-hero">
                            <i class="bi bi-rocket-takeoff me-2"></i>Get Started
                        </a>
                        <a href="#features" class="btn btn-outline-light btn-hero">
                            <i class="bi bi-info-circle me-2"></i>Learn More
                        </a>
                    </div>
                </div>
                <div class="col-lg-6 text-center">
                    <div class="hero-image">
                        <i class="bi bi-building-fill" style="font-size: 15rem; opacity: 0.3;"></i>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Features Section -->
    <section id="features" class="features-section">
        <div class="container">
            <h2 class="section-title">Powerful Features</h2>
            <div class="row">
                <div class="col-lg-4 col-md-6">
                    <div class="feature-card">
                        <div class="feature-icon primary">
                            <i class="bi bi-building"></i>
                        </div>
                        <h3 class="feature-title">Property Management</h3>
                        <p class="feature-description">
                            Manage multiple properties with ease. Track residential, commercial, and mixed-use properties 
                            with detailed information and categorization.
                        </p>
                    </div>
                </div>
                <div class="col-lg-4 col-md-6">
                    <div class="feature-card">
                        <div class="feature-icon success">
                            <i class="bi bi-house-door"></i>
                        </div>
                        <h3 class="feature-title">Unit Management</h3>
                        <p class="feature-description">
                            Organize units within properties, track availability, set rental rates, 
                            and manage unit-specific details efficiently.
                        </p>
                    </div>
                </div>
                <div class="col-lg-4 col-md-6">
                    <div class="feature-card">
                        <div class="feature-icon info">
                            <i class="bi bi-people"></i>
                        </div>
                        <h3 class="feature-title">Tenant Management</h3>
                        <p class="feature-description">
                            Complete tenant profiles with contact information, emergency contacts, 
                            document management, and household companion tracking.
                        </p>
                    </div>
                </div>
                <div class="col-lg-4 col-md-6">
                    <div class="feature-card">
                        <div class="feature-icon warning">
                            <i class="bi bi-file-earmark-text"></i>
                        </div>
                        <h3 class="feature-title">Lease Management</h3>
                        <p class="feature-description">
                            Create and manage lease agreements, track lease terms, 
                            monitor expiration dates, and handle lease renewals.
                        </p>
                    </div>
                </div>
                <div class="col-lg-4 col-md-6">
                    <div class="feature-card">
                        <div class="feature-icon danger">
                            <i class="bi bi-receipt"></i>
                        </div>
                        <h3 class="feature-title">Billing & Invoicing</h3>
                        <p class="feature-description">
                            Automated rent billing, water bill management, invoice generation, 
                            payment tracking, and financial reporting.
                        </p>
                    </div>
                </div>
                <div class="col-lg-4 col-md-6">
                    <div class="feature-card">
                        <div class="feature-icon secondary">
                            <i class="bi bi-graph-up"></i>
                        </div>
                        <h3 class="feature-title">Analytics & Reports</h3>
                        <p class="feature-description">
                            Comprehensive dashboards, occupancy rates, revenue tracking, 
                            performance metrics, and detailed financial reports.
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Carousel Section -->
    <section id="gallery" class="carousel-section">
        <div class="container">
            <h2 class="section-title">System Screenshots</h2>
            <div id="systemCarousel" class="carousel slide" data-bs-ride="carousel">
                <div class="carousel-indicators">
                    <button type="button" data-bs-target="#systemCarousel" data-bs-slide-to="0" class="active"></button>
                    <button type="button" data-bs-target="#systemCarousel" data-bs-slide-to="1"></button>
                    <button type="button" data-bs-target="#systemCarousel" data-bs-slide-to="2"></button>
                    <button type="button" data-bs-target="#systemCarousel" data-bs-slide-to="3"></button>
                    <button type="button" data-bs-target="#systemCarousel" data-bs-slide-to="4"></button>
                </div>
                <div class="carousel-inner">
                    <div class="carousel-item active">
                        <img src="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='800' height='500' viewBox='0 0 800 500'%3E%3Crect width='800' height='500' fill='%23f8f9fa'/%3E%3Crect x='50' y='50' width='700' height='400' fill='%23ffffff' stroke='%23dee2e6' stroke-width='2' rx='10'/%3E%3Ctext x='400' y='200' text-anchor='middle' font-family='Arial' font-size='24' fill='%232e59d9'%3EAdmin Dashboard%3C/text%3E%3Ctext x='400' y='250' text-anchor='middle' font-family='Arial' font-size='16' fill='%236c757d'%3EComprehensive analytics and KPI tracking%3C/text%3E%3C/svg%3E" class="d-block w-100" alt="Admin Dashboard">
                        <div class="carousel-caption">
                            <h5>Admin Dashboard</h5>
                            <p>Comprehensive analytics and KPI tracking for property management</p>
                        </div>
                    </div>
                    <div class="carousel-item">
                        <img src="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='800' height='500' viewBox='0 0 800 500'%3E%3Crect width='800' height='500' fill='%23f8f9fa'/%3E%3Crect x='50' y='50' width='700' height='400' fill='%23ffffff' stroke='%23dee2e6' stroke-width='2' rx='10'/%3E%3Ctext x='400' y='200' text-anchor='middle' font-family='Arial' font-size='24' fill='%2328a745'%3EProperty Management%3C/text%3E%3Ctext x='400' y='250' text-anchor='middle' font-family='Arial' font-size='16' fill='%236c757d'%3EManage multiple properties with detailed information%3C/text%3E%3C/svg%3E" class="d-block w-100" alt="Property Management">
                        <div class="carousel-caption">
                            <h5>Property Management</h5>
                            <p>Manage multiple properties with detailed information and categorization</p>
                        </div>
                    </div>
                    <div class="carousel-item">
                        <img src="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='800' height='500' viewBox='0 0 800 500'%3E%3Crect width='800' height='500' fill='%23f8f9fa'/%3E%3Crect x='50' y='50' width='700' height='400' fill='%23ffffff' stroke='%23dee2e6' stroke-width='2' rx='10'/%3E%3Ctext x='400' y='200' text-anchor='middle' font-family='Arial' font-size='24' fill='%2317a2b8'%3ETenant Portal%3C/text%3E%3Ctext x='400' y='250' text-anchor='middle' font-family='Arial' font-size='16' fill='%236c757d'%3ESelf-service portal for tenants%3C/text%3E%3C/svg%3E" class="d-block w-100" alt="Tenant Portal">
                        <div class="carousel-caption">
                            <h5>Tenant Portal</h5>
                            <p>Self-service portal for tenants to manage their accounts</p>
                        </div>
                    </div>
                    <div class="carousel-item">
                        <img src="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='800' height='500' viewBox='0 0 800 500'%3E%3Crect width='800' height='500' fill='%23f8f9fa'/%3E%3Crect x='50' y='50' width='700' height='400' fill='%23ffffff' stroke='%23dee2e6' stroke-width='2' rx='10'/%3E%3Ctext x='400' y='200' text-anchor='middle' font-family='Arial' font-size='24' fill='%23dc3545'%3EBilling System%3C/text%3E%3Ctext x='400' y='250' text-anchor='middle' font-family='Arial' font-size='16' fill='%236c757d'%3EAutomated billing and payment tracking%3C/text%3E%3C/svg%3E" class="d-block w-100" alt="Billing System">
                        <div class="carousel-caption">
                            <h5>Billing System</h5>
                            <p>Automated billing and payment tracking with detailed reports</p>
                        </div>
                    </div>
                    <div class="carousel-item">
                        <img src="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='800' height='500' viewBox='0 0 800 500'%3E%3Crect width='800' height='500' fill='%23f8f9fa'/%3E%3Crect x='50' y='50' width='700' height='400' fill='%23ffffff' stroke='%23dee2e6' stroke-width='2' rx='10'/%3E%3Ctext x='400' y='200' text-anchor='middle' font-family='Arial' font-size='24' fill='%236c757d'%3EReports & Analytics%3C/text%3E%3Ctext x='400' y='250' text-anchor='middle' font-family='Arial' font-size='16' fill='%236c757d'%3EDetailed reports and performance analytics%3C/text%3E%3C/svg%3E" class="d-block w-100" alt="Reports & Analytics">
                        <div class="carousel-caption">
                            <h5>Reports & Analytics</h5>
                            <p>Detailed reports and performance analytics for informed decisions</p>
                        </div>
                    </div>
                </div>
                <button class="carousel-control-prev" type="button" data-bs-target="#systemCarousel" data-bs-slide="prev">
                    <span class="carousel-control-prev-icon"></span>
                </button>
                <button class="carousel-control-next" type="button" data-bs-target="#systemCarousel" data-bs-slide="next">
                    <span class="carousel-control-next-icon"></span>
                </button>
            </div>
        </div>
    </section>


    <!-- Benefits Section -->
    <section id="benefits" class="benefits-section">
        <div class="container">
            <h2 class="section-title">Why Choose PMS(Lease)?</h2>
            <div class="row">
                <div class="col-lg-6">
                    <div class="benefit-item">
                        <div class="benefit-icon">
                            <i class="bi bi-shield-check"></i>
                        </div>
                        <div class="benefit-content">
                            <h5>Secure & Reliable</h5>
                            <p>Enterprise-grade security with encrypted data storage and secure user authentication.</p>
                        </div>
                    </div>
                    <div class="benefit-item">
                        <div class="benefit-icon">
                            <i class="bi bi-lightning"></i>
                        </div>
                        <div class="benefit-content">
                            <h5>Fast & Efficient</h5>
                            <p>Optimized performance with instant data processing and real-time updates.</p>
                        </div>
                    </div>
                    <div class="benefit-item">
                        <div class="benefit-icon">
                            <i class="bi bi-phone"></i>
                        </div>
                        <div class="benefit-content">
                            <h5>Mobile Responsive</h5>
                            <p>Access your property management system from any device, anywhere.</p>
                        </div>
                    </div>
                </div>
                <div class="col-lg-6">
                    <div class="benefit-item">
                        <div class="benefit-icon">
                            <i class="bi bi-graph-up-arrow"></i>
                        </div>
                        <div class="benefit-content">
                            <h5>Scalable Solution</h5>
                            <p>Grows with your business from single properties to large portfolios.</p>
                        </div>
                    </div>
                    <div class="benefit-item">
                        <div class="benefit-icon">
                            <i class="bi bi-headset"></i>
                        </div>
                        <div class="benefit-content">
                            <h5>Expert Support</h5>
                            <p>Dedicated support team with property management expertise.</p>
                        </div>
                    </div>
                    <div class="benefit-item">
                        <div class="benefit-icon">
                            <i class="bi bi-arrow-repeat"></i>
                        </div>
                        <div class="benefit-content">
                            <h5>Easy Integration</h5>
                            <p>Seamless integration with existing systems and third-party applications.</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>


    <!-- Footer -->
    <footer id="contact" class="footer">
        <div class="container">
            <div class="row">
                <div class="col-lg-4">
                    <h5><i class="bi bi-building-fill me-2" style="color: white; opacity: 1;"></i>PMS(Lease)</h5>
                    <p>Professional Property Management System designed for modern real estate professionals.</p>
                    <div class="social-links">
                        <a href="#" class="me-3"><i class="bi bi-facebook"></i></a>
                        <a href="#" class="me-3"><i class="bi bi-twitter"></i></a>
                        <a href="#" class="me-3"><i class="bi bi-linkedin"></i></a>
                        <a href="#"><i class="bi bi-instagram"></i></a>
                    </div>
                </div>
                <div class="col-lg-2">
                    <h5>Features</h5>
                    <ul class="list-unstyled">
                        <li><a href="#">Property Management</a></li>
                        <li><a href="#">Tenant Portal</a></li>
                        <li><a href="#">Billing System</a></li>
                        <li><a href="#">Reports</a></li>
                    </ul>
                </div>
                <div class="col-lg-4">
                    <h5>Contact Info</h5>
                    <p><i class="bi bi-envelope me-2"></i>pms.jpe001@gmail.com</p>
                    <p><i class="bi bi-telephone me-2"></i>+63 9161951432</p>
                    <p><i class="bi bi-geo-alt me-2"></i>123 Sesame Street, New York, NY </p>
                </div>
            </div>
            <hr class="my-4">
            <div class="row align-items-center">
                <div class="col-md-6">
                    <p class="mb-0">&copy; 2025  PMS(Lease). A Thesis Requirement for BSCS, Arellano University.</p>
                </div>
                <div class="col-md-6 text-md-end">
                </div>
            </div>
        </div>
    </footer>

    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    
    <!-- Custom JS -->
    <script>
        // Smooth scrolling for navigation links
        document.querySelectorAll('a[href^="#"]').forEach(anchor => {
            anchor.addEventListener('click', function (e) {
                e.preventDefault();
                const target = document.querySelector(this.getAttribute('href'));
                if (target) {
                    target.scrollIntoView({
                        behavior: 'smooth',
                        block: 'start'
                    });
                }
            });
        });

        // Add animation on scroll
        const observerOptions = {
            threshold: 0.1,
            rootMargin: '0px 0px -50px 0px'
        };

        const observer = new IntersectionObserver((entries) => {
            entries.forEach(entry => {
                if (entry.isIntersecting) {
                    entry.target.classList.add('fade-in-up');
                }
            });
        }, observerOptions);

        // Observe all feature cards
        document.querySelectorAll('.feature-card').forEach(card => {
            observer.observe(card);
        });

        // Auto-advance carousel
        const carousel = document.getElementById('systemCarousel');
        if (carousel) {
            setInterval(() => {
                const nextButton = carousel.querySelector('.carousel-control-next');
                if (nextButton) {
                    nextButton.click();
                }
            }, 5000); // Change slide every 5 seconds
        }
    </script>
</body>
</html>
