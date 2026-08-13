<?php
require_once 'config.php';

// React App Base URL
// Change this to your production URL when deploying
define('REACT_APP_URL', 'http://localhost:5173');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>CHEP - Smart Hospital Management System</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">

    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        body { background: #f5f7fb; }
        .hero {
            background: linear-gradient(135deg, #2563eb 0%, #1e40af 40%, #0f766e 100%);
            color: #fff;
            padding: 80px 0 60px;
        }
        .hero h1 { font-weight: 700; }
        .glass {
            background: rgba(255,255,255,0.08);
            border-radius: 20px;
            border: 1px solid rgba(255,255,255,0.2);
            backdrop-filter: blur(10px);
        }
        .role-card { transition: all 0.25s ease; }
        .role-card:hover {
            transform: translateY(-6px);
            box-shadow: 0 16px 35px rgba(15,23,42,0.18);
        }
        .section-title { font-weight: 700; margin-bottom: 1.5rem; }
        .feature-highlight {
            border: 2px solid #5b7cff;
            background: linear-gradient(135deg, #eef3ff 0%, #fff 55%, #f7fbff 100%);
            box-shadow: 0 12px 28px rgba(91,124,255,0.12);
        }
        .feature-highlight .card-title { color: #4f6dff; }
        .payroll-card {
            border: 2px solid #00d084;
            background: linear-gradient(135deg, #ebfff6 0%, #fff 55%, #f5fffb 100%);
            box-shadow: 0 12px 28px rgba(0,208,132,0.12);
        }
        .payroll-card .card-title { color: #00b86f; }
        .pwa-card {
            border: 2px solid #ffb400;
            background: linear-gradient(135deg, #fff8da 0%, #fff 55%, #fffdf2 100%);
            box-shadow: 0 12px 28px rgba(255,180,0,0.12);
        }
        .pwa-card .card-title { color: #ff9f00; }
        .icu-card {
            border: 2px solid #000000;
            background: linear-gradient(135deg, #fff 0%, #fbfbfb 55%, #f1f5f9 100%);
            box-shadow: 0 12px 28px rgba(17,17,17,0.14);
        }
        .icu-card .card-title { color: #000000; }
        .btn-launch-icu {
            background: linear-gradient(135deg, #000000, #3b3b3b);
            border: none;
            color: #fff;
            font-weight: 600;
            transition: all 0.3s ease;
            box-shadow: 0 4px 15px rgba(17,17,17,0.34);
        }
        .btn-launch-icu:hover {
            background: linear-gradient(135deg, #1a1a1a, #4b4b4b);
            box-shadow: 0 6px 20px rgba(17,17,17,0.48);
            color: #fff;
            transform: translateY(-1px);
        }
        .forecast-card-home {
            border: 2px solid #27c2ff;
            background: linear-gradient(135deg, #e9f9ff 0%, #fff 55%, #f3fcff 100%);
            box-shadow: 0 12px 28px rgba(39,194,255,0.12);
        }
        .forecast-card-home .card-title { color: #0697df; }
        .btn-launch-forecast {
            background: linear-gradient(135deg, #39c8ff, #11aef2);
            border: none;
            color: #fff;
            font-weight: 600;
            transition: all 0.3s ease;
            box-shadow: 0 4px 15px rgba(17,174,242,0.4);
        }
        .btn-launch-forecast:hover {
            background: linear-gradient(135deg, #57d4ff, #149de2);
            box-shadow: 0 6px 20px rgba(17,174,242,0.52);
            color: #fff;
            transform: translateY(-1px);
        }
        .triage-card-home {
            border: 2px solid #d7263d;
            background: linear-gradient(135deg, #fff1f3 0%, #fff 55%, #fff7f8 100%);
            box-shadow: 0 12px 28px rgba(215,38,61,0.16);
        }
        .triage-card-home .card-title {
            color: #c81e37;
        }
        .triage-icon {
            color: #d7263d;
        }
        .badge-triage-dark {
            background: #c81e37;
            color: #fff;
        }
        .badge-triage-soft {
            background: #e63946;
            color: #fff;
        }
        .btn-launch-triage {
            background: linear-gradient(135deg, #e63946, #c81e37);
            border: none;
            color: #fff;
            font-weight: 600;
            transition: all 0.3s ease;
            box-shadow: 0 4px 15px rgba(215,38,61,0.42);
        }
        .btn-launch-triage:hover {
            background: linear-gradient(135deg, #ef4d5a, #d7263d);
            box-shadow: 0 6px 20px rgba(215,38,61,0.54);
            color: #fff;
            transform: translateY(-1px);
        }
        .btn-outline-triage {
            color: #d7263d;
            border-color: #d7263d;
        }
        .btn-outline-triage:hover {
            background: #d7263d;
            border-color: #d7263d;
            color: #fff;
        }
        .education-card-home {
            border: 2px solid #ff4f93;
            background: linear-gradient(135deg, #fff1f7 0%, #fff 55%, #fff7fb 100%);
            box-shadow: 0 12px 28px rgba(255,79,147,0.14);
        }
        .education-card-home .card-title {
            color: #ff4f93;
        }
        .btn-launch-education {
            background: linear-gradient(135deg, #ff5f9e, #ff3f7f);
            border: none;
            color: #fff;
            font-weight: 600;
            transition: all 0.3s ease;
            box-shadow: 0 4px 15px rgba(255,79,147,0.38);
        }
        .btn-launch-education:hover {
            background: linear-gradient(135deg, #ff74ac, #ff4f93);
            box-shadow: 0 6px 20px rgba(255,79,147,0.5);
            color: #fff;
            transform: translateY(-1px);
        }
        .symptom-card-home {
            border: 2px solid #f6c500;
            background: linear-gradient(135deg, #fff9da 0%, #fff 55%, #fffef4 100%);
            box-shadow: 0 12px 28px rgba(246,197,0,0.14);
        }
        .symptom-card-home .card-title {
            color: #c79a00;
        }
        .btn-launch-symptom {
            background: linear-gradient(135deg, #ffd54f, #ffca28);
            border: none;
            color: #4b3a00;
            font-weight: 600;
            transition: all 0.3s ease;
            box-shadow: 0 4px 15px rgba(246,197,0,0.35);
        }
        .btn-launch-symptom:hover {
            background: linear-gradient(135deg, #ffe16e, #ffd54f);
            box-shadow: 0 6px 20px rgba(246,197,0,0.48);
            color: #3f3000;
            transform: translateY(-1px);
        }
        .react-status-pill {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            font-size: 0.72rem;
            padding: 3px 10px;
            border-radius: 20px;
            font-weight: 600;
            margin-bottom: 10px;
        }
        .pill-online  { background: #d1fae5; color: #065f46; border: 1px solid #6ee7b7; }
        .pill-offline { background: #fee2e2; color: #991b1b; border: 1px solid #fca5a5; }
        .btn-launch-tele {
            background: linear-gradient(135deg, #6f88ff, #8b5dff);
            border: none;
            color: #fff;
            font-weight: 600;
            transition: all 0.3s ease;
            box-shadow: 0 4px 15px rgba(111,136,255,0.4);
        }
        .btn-launch-tele:hover {
            background: linear-gradient(135deg, #84a0ff, #9a72ff);
            box-shadow: 0 6px 20px rgba(111,136,255,0.58);
            color: #fff;
            transform: translateY(-1px);
        }
        .btn-launch-payroll {
            background: linear-gradient(135deg, #14d78f, #00bd74);
            border: none;
            color: #fff;
            font-weight: 600;
            transition: all 0.3s ease;
            box-shadow: 0 4px 15px rgba(20,215,143,0.4);
        }
        .btn-launch-payroll:hover {
            background: linear-gradient(135deg, #2be6a1, #00cc7f);
            box-shadow: 0 6px 20px rgba(20,215,143,0.58);
            color: #fff;
            transform: translateY(-1px);
        }
    </style>
</head>
<body>

<section class="hero">
    <div class="container">
        <div class="row align-items-center g-4">
            <div class="col-lg-7">
                <h1 class="display-5 mb-3">CHEP - Complete Hospital Ecosystem Platform</h1>
                <p class="lead mb-4">
                    A complete hospital management system with Reception, Doctors, Billing, Pharmacy, Lab,
                    Admin analytics and public patient portal - all integrated in one platform.
                </p>
                <div class="d-flex flex-wrap gap-3">
                    <a href="login.php" class="btn btn-light btn-lg">
                        <i class="bi bi-box-arrow-in-right me-2"></i>Login to Hospital System
                    </a>
                    <a href="public/patient_portal.php" class="btn btn-outline-light btn-lg">
                        <i class="bi bi-person-badge me-2"></i>Patient Portal
                    </a>
                </div>
                <div class="mt-4">
                    <span class="badge bg-success me-2"><i class="bi bi-check-circle me-1"></i>Multi-role</span>
                    <span class="badge bg-info me-2"><i class="bi bi-phone me-1"></i>Mobile friendly</span>
                    <span class="badge bg-warning text-dark"><i class="bi bi-printer me-1"></i>Print-ready bills</span>
                </div>
            </div>
            <div class="col-lg-5">
                <div class="glass p-4">
                    <h5 class="mb-3"><i class="bi bi-hospital me-2"></i>Quick Role Shortcuts</h5>
                    <div class="row g-3">
                        <div class="col-6"><a href="login.php" class="btn btn-dark w-100"><i class="bi bi-shield-lock me-1"></i>Admin</a></div>
                        <div class="col-6"><a href="login.php" class="btn btn-primary w-100"><i class="bi bi-people me-1"></i>Reception</a></div>
                        <div class="col-6"><a href="login.php" class="btn btn-success w-100"><i class="bi bi-stethoscope me-1"></i>Doctor</a></div>
                        <div class="col-6"><a href="login.php" class="btn btn-warning w-100"><i class="bi bi-receipt me-1"></i>Billing</a></div>
                        <div class="col-6"><a href="login.php" class="btn btn-info w-100"><i class="bi bi-capsule-pill me-1"></i>Pharmacy</a></div>
                        <div class="col-6"><a href="login.php" class="btn btn-outline-light w-100"><i class="bi bi-flask me-1"></i>Lab</a></div>
                    </div>
                    <p class="small text-white-50 mt-3 mb-0">Demo login: <code>admin@hospital.com / password</code></p>
                </div>
            </div>
        </div>
    </div>
</section>

<section class="py-5">
    <div class="container">
        <h2 class="section-title text-center mb-4">Hospital Features & Modules</h2>
        <p class="text-center text-muted mb-5">
            CHEP digitizes the complete hospital workflow - from patient registration and appointments
            to billing, pharmacy, laboratory and admin analytics.
        </p>

        <div class="row g-4">
            <div class="col-md-4">
                <div class="card role-card h-100 shadow-sm">
                    <div class="card-body">
                        <h5 class="card-title"><i class="bi bi-people text-primary me-2"></i>Reception & Registration</h5>
                        <p class="card-text text-muted">Register patients, maintain demographics and book appointments with doctors using fixed time slots and QR codes.</p>
                        <span class="badge bg-primary">Add / Edit Patients</span>
                        <span class="badge bg-secondary">QR Appointment Slip</span>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card role-card h-100 shadow-sm">
                    <div class="card-body">
                        <h5 class="card-title"><i class="bi bi-person-heart text-success me-2"></i>Doctor Workspace</h5>
                        <p class="card-text text-muted">See today's schedule, write digital prescriptions, request lab tests and complete visits for seamless billing.</p>
                        <span class="badge bg-success">OPD Schedule</span>
                        <span class="badge bg-info">Digital Prescriptions</span>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card role-card h-100 shadow-sm">
                    <div class="card-body">
                        <h5 class="card-title"><i class="bi bi-shield-lock text-dark me-2"></i>Admin & Analytics</h5>
                        <p class="card-text text-muted">Control users and roles, monitor KPIs, track revenue and review all actions through the activity log.</p>
                        <span class="badge bg-dark">User Management</span>
                        <span class="badge bg-warning text-dark">Dashboards</span>
                    </div>
                </div>
            </div>
        </div>

        <div class="row g-4 mt-2">
            <div class="col-md-4">
                <div class="card role-card h-100 shadow-sm">
                    <div class="card-body">
                        <h5 class="card-title"><i class="bi bi-receipt-cutoff text-warning me-2"></i>OPD Billing</h5>
                        <p class="card-text text-muted">Build bills with multiple services, procedures and medicines, apply discounts and print receipts in one click.</p>
                        <span class="badge bg-warning text-dark">Dynamic Items</span>
                        <span class="badge bg-success">Paid / Pending</span>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card role-card h-100 shadow-sm">
                    <div class="card-body">
                        <h5 class="card-title"><i class="bi bi-capsule text-info me-2"></i>Pharmacy Inventory</h5>
                        <p class="card-text text-muted">Maintain stock, highlight low stock and expiry dates and dispense drugs against prescriptions.</p>
                        <span class="badge bg-info">Stock Alerts</span>
                        <span class="badge bg-danger">Expiry Tracking</span>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card role-card h-100 shadow-sm">
                    <div class="card-body">
                        <h5 class="card-title"><i class="bi bi-flask2 text-danger me-2"></i>Laboratory</h5>
                        <p class="card-text text-muted">Receive investigations requested by doctors and upload digital reports visible to doctors and patients.</p>
                        <span class="badge bg-danger">Urgent Queue</span>
                        <span class="badge bg-secondary">Digital Reports</span>
                    </div>
                </div>
            </div>
        </div>

        <div class="row mt-5 align-items-center">
            <div class="col-md-7">
                <h3 class="mb-3"><i class="bi bi-globe2 text-primary me-2"></i>Public & Patient Access</h3>
                <p class="text-muted">Patients can check upcoming appointments, download bills and view lab reports without any staff login.</p>
                <ul class="text-muted">
                    <li>QR-based appointment verification at front desk</li>
                    <li>Self-service patient portal for bills and reports</li>
                    <li>Separate internal login for every hospital role</li>
                </ul>
            </div>
            <div class="col-md-5 text-md-end text-center">
                <a href="public/patient_portal.php" class="btn btn-outline-primary mb-2"><i class="bi bi-person-badge me-1"></i> Open Patient Portal</a>
            </div>
        </div>
    </div>
</section>

<section class="py-5 bg-light border-top">
    <div class="container">
        <h2 class="section-title text-center mb-3">Add-on Features</h2>
        <p class="text-center text-muted mb-3">
            Extend CHEP with advanced modules that bring automation, analytics and convenience for patients and staff.
        </p>
        <div class="text-center mb-3">
            <a href="all-features.php" class="btn btn-dark px-4">
                <i class="bi bi-grid-3x3-gap me-2"></i>View All Features
            </a>
        </div>
        <div class="row g-4">
            <div class="col-md-4">
                <div class="card role-card feature-highlight h-100 shadow">
                    <div class="card-body d-flex flex-column">
                        <div class="d-flex align-items-center mb-2">
                            <i class="bi bi-camera-video-fill me-2" style="font-size:1.8rem; color:#5b7cff;"></i>
                            <h5 class="card-title mb-0">Video Telemedicine</h5>
                        </div>
                        <p class="card-text text-muted flex-grow-1">
                            Start instant HD video consultations with patients. Features secure WebRTC video/audio,
                            screen sharing, real-time chat and built-in e-prescription tools running inside CHEP.
                        </p>
                        <div class="mb-3">
                            <span class="badge" style="background:#1f6fff; color:#fff;">Live Video Calls</span>
                            <span class="badge" style="background:#00b86f; color:#fff;">Digital Prescriptions</span>
                            <span class="badge" style="background:#21d4fd; color:#082f49;">Screen Sharing</span>
                            <span class="badge" style="background:#8b9bb2; color:#fff;">Patient Notes</span>
                        </div>
                        <div class="d-grid gap-2 mt-auto">
                            <a href="telemedicine/index.php" class="btn btn-launch-tele">
                                <i class="bi bi-play-circle-fill me-2"></i>Start Consultation
                            </a>
                            <button class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#telemedicineInfoModal">
                                <i class="bi bi-info-circle me-2"></i>Learn More
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-md-4">
                <div class="card role-card payroll-card h-100 shadow">
                    <div class="card-body d-flex flex-column">
                        <div class="d-flex align-items-center mb-2">
                            <i class="bi bi-cash-coin me-2" style="font-size:1.8rem; color:#00c97d;"></i>
                            <h5 class="card-title mb-0">Attendance & Payroll</h5>
                        </div>
                        <p class="card-text text-muted flex-grow-1">
                            Track attendance, manage leave, define salary structures, calculate monthly payroll and generate payslips in one dashboard.
                        </p>
                        <div class="mb-3">
                            <span class="badge" style="background:#00b86f; color:#fff;">Time Tracking</span>
                            <span class="badge" style="background:#2f80ff; color:#fff;">Leave Control</span>
                            <span class="badge" style="background:#293241; color:#fff;">Payslips</span>
                        </div>
                        <div class="d-grid gap-2 mt-auto">
                            <a href="payroll/index.php" class="btn btn-launch-payroll">
                                <i class="bi bi-currency-rupee me-2"></i>Open Payroll
                            </a>
                            <button class="btn btn-outline-success" data-bs-toggle="modal" data-bs-target="#payrollInfoModal">
                                <i class="bi bi-info-circle me-2"></i>Learn More
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-md-4">
                <div class="card role-card pwa-card h-100 shadow">
                    <div class="card-body d-flex flex-column">
                        <div class="d-flex align-items-center mb-2">
                            <i class="bi bi-phone-fill me-2" style="font-size:1.8rem; color:#ffae00;"></i>
                            <h5 class="card-title mb-0">Patient Mobile App</h5>
                        </div>
                        <p class="card-text text-muted flex-grow-1">
                            Access appointments, bills, reports and personal reminders from one installable patient app connected to CHEP records.
                        </p>
                        <div class="mb-3">
                            <span class="badge" style="background:#ffca28; color:#111;">Installable</span>
                            <span class="badge" style="background:#26d7ff; color:#083344;">Appointments</span>
                            <span class="badge" style="background:#19b56b; color:#fff;">Reminders</span>
                        </div>
                        <div class="d-grid gap-2 mt-auto">
                            <a href="pwa/index.php" target="_blank" class="btn" style="background:linear-gradient(135deg,#ffca28,#ffb300); border:none; color:#111;">
                                <i class="bi bi-phone-fill me-2"></i>Open PWA
                            </a>
                            <button class="btn btn-outline-warning" style="border-color:#ffb300; color:#ffb300;" data-bs-toggle="modal" data-bs-target="#pwaInfoModal">
                                <i class="bi bi-info-circle me-2"></i>Learn More
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-md-4">
                <div class="card role-card triage-card-home h-100 shadow">
                    <div class="card-body d-flex flex-column">
                        <div class="d-flex align-items-center mb-2">
                            <i class="bi bi-activity me-2 triage-icon" style="font-size:1.8rem;"></i>
                            <h5 class="card-title mb-0">Smart Triage Engine</h5>
                        </div>
                        <p class="card-text text-muted flex-grow-1">
                            When a patient registers, the system analyzes age, vital signs, symptoms and medical history
                            to calculate severity and assign emergency priority automatically.
                        </p>
                        <div class="mb-3">
                            <span class="badge badge-triage-dark">Severity Score</span>
                            <span class="badge badge-triage-soft">Emergency Queue</span>
                            <span class="badge bg-dark">Priority Queue</span>
                        </div>
                        <div class="d-grid gap-2 mt-auto">
                            <a href="triage/index.php" class="btn btn-launch-triage">
                                <i class="bi bi-heart-pulse-fill me-2"></i>View Triage Flow
                            </a>
                            <button class="btn btn-outline-triage" data-bs-toggle="modal" data-bs-target="#triageInfoModal">
                                <i class="bi bi-info-circle me-2"></i>How It Works
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-md-4">
                <div class="card role-card icu-card h-100 shadow">
                    <div class="card-body d-flex flex-column">
                        <div class="d-flex align-items-center mb-2">
                            <i class="bi bi-clipboard2-pulse-fill me-2" style="font-size:1.8rem; color:#000000;"></i>
                            <h5 class="card-title mb-0">ICU / Critical Risk Prediction</h5>
                        </div>
                        <p class="card-text text-muted flex-grow-1">
                            Predict ICU requirement probability with risk percentage, confidence score and early warning alerts for faster escalation.
                        </p>
                        <div class="mb-3">
                            <span class="badge" style="background:#111; color:#fff;">Risk %</span>
                            <span class="badge" style="background: #fff; color:#111; border:1px solid #cbd5e1;">Confidence</span>
                            <span class="badge" style="background:#7c8798; color:#fff;">Early Alerts</span>
                        </div>
                        <div class="d-grid gap-2 mt-auto">
                            <a href="icu/index.php" class="btn btn-launch-icu">
                                <i class="bi bi-graph-up-arrow me-2"></i>Open ICU Prediction
                            </a>
                            <button class="btn btn-outline-dark" data-bs-toggle="modal" data-bs-target="#icuInfoModal">
                                <i class="bi bi-info-circle me-2"></i>How It Works
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-md-4">
                <div class="card role-card forecast-card-home h-100 shadow">
                    <div class="card-body d-flex flex-column">
                        <div class="d-flex align-items-center mb-2">
                            <i class="bi bi-bar-chart-line-fill me-2" style="font-size:1.8rem; color:#08a4ef;"></i>
                            <h5 class="card-title mb-0">Bed Occupancy Forecasting</h5>
                        </div>
                        <p class="card-text text-muted flex-grow-1">
                            Predict future bed demand trends using regression-style forecasting so hospital leaders can reduce overcrowding,
                            allocate resources earlier and optimize staff scheduling with confidence.
                        </p>
                        <div class="mb-3">
                            <span class="badge" style="background:#23d4ff; color:#083344;">Demand Trend</span>
                            <span class="badge" style="background:#2f80ff; color:#fff;">Capacity Planning</span>
                            <span class="badge" style="background: #fff; color:#111; border:1px solid #27c2ff;">Overload Risk</span>
                        </div>
                        <div class="d-grid gap-2 mt-auto">
                            <a href="forecast/index.php" class="btn btn-launch-forecast">
                                <i class="bi bi-bar-chart-line me-2"></i>Open Forecasting
                            </a>
                            <button class="btn btn-outline-info" data-bs-toggle="modal" data-bs-target="#forecastInfoModal">
                                <i class="bi bi-info-circle me-2"></i>How It Works
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-md-4">
                <div class="card role-card education-card-home h-100 shadow">
                    <div class="card-body d-flex flex-column">
                        <div class="d-flex align-items-center mb-2">
                            <i class="bi bi-book-half me-2" style="font-size:1.8rem; color:#ff4f93;"></i>
                            <h5 class="card-title mb-0">Health Education Center</h5>
                        </div>
                        <p class="card-text text-muted flex-grow-1">
                            Comprehensive health knowledge base with doctor-authored articles, YouTube video library,
                            disease-specific guides, prevention tips and searchable health resources for patients.
                        </p>
                        <div class="mb-3">
                            <span class="badge" style="background:#2f80ff; color:#fff;">Article CMS</span>
                            <span class="badge" style="background:#ff5f9e; color:#fff;">Video Library</span>
                            <span class="badge" style="background:#19b56b; color:#fff;">Health Tips</span>
                        </div>
                        <div class="d-grid gap-2 mt-auto">
                            <a href="education/index.php" class="btn btn-launch-education">
                                <i class="bi bi-book me-2"></i>Browse Library
                            </a>
                            <button class="btn btn-outline-danger" style="color:#ff4f93; border-color:#ff4f93;" data-bs-toggle="modal" data-bs-target="#educationInfoModal">
                                <i class="bi bi-info-circle me-2"></i>Learn More
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-md-4">
                <div class="card role-card symptom-card-home h-100 shadow">
                    <div class="card-body d-flex flex-column">
                        <div class="d-flex align-items-center mb-2">
                            <i class="bi bi-robot me-2" style="font-size:1.8rem; color:#f6c500;"></i>
                            <div>
                                <h5 class="card-title mb-0">AI Symptom Checker</h5>
                                <span class="badge text-bg-warning mt-1">NEW</span>
                            </div>
                        </div>
                        <p class="card-text text-muted mb-3">
                            AI-powered health intelligence for symptom analysis, disease prediction, drug suggestions and heart disease risk assessment.
                        </p>
                        <div class="mb-3">
                            <span class="badge" style="background:#f59e0b; color:#fff;">Symptom Analysis</span>
                            <span class="badge" style="background:#8b5cf6; color:#fff;">ML Powered</span>
                            <span class="badge" style="background:#ef4444; color:#fff;">Disease Prediction</span>
                            <span class="badge" style="background:#16a34a; color:#fff;">Drug Suggestions</span>
                            <span class="badge" style="background:#0f766e; color:#fff;">Heart Risk Assessment</span>
                        </div>
                        <div class="d-grid gap-2 mt-auto">
                            <a href="symptom_checker/index.php" class="btn btn-launch-symptom">
                                <i class="bi bi-stars me-2"></i>Check Symptoms with AI
                            </a>
                            <button class="btn btn-outline-warning" style="border-color:#f6c500; color:#c79a00;" data-bs-toggle="modal" data-bs-target="#symptomCheckerInfoModal">
                                <i class="bi bi-info-circle me-2"></i>Learn More
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="row mt-5">
            <div class="col-12">
                <div class="card border-primary">
                    <div class="card-body text-center py-4">
                        <h5 class="card-title"><i class="bi bi-lightbulb text-warning me-2"></i>Need a Custom Feature?</h5>
                        <p class="text-muted mb-3">We can develop custom modules tailored to your hospital's specific requirements.</p>
                        <a href="mailto:support@mediconnect360.com" class="btn btn-primary">
                            <i class="bi bi-envelope me-2"></i>Request Feature Development
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<div class="modal fade" id="telemedicineInfoModal" tabindex="-1" aria-labelledby="telemedicineInfoModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header" style="background:linear-gradient(135deg,#667eea,#764ba2);">
                <h5 class="modal-title text-white" id="telemedicineInfoModalLabel">
                    <i class="bi bi-camera-video-fill me-2"></i>How Telemedicine Works
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="row g-4">
                    <div class="col-md-6">
                        <h6><i class="bi bi-person-check text-primary me-2"></i>1. Create the session</h6>
                        <p class="text-muted small mb-0">Staff or doctor selects the doctor, patient and consultation details, then creates a telemedicine meeting.</p>
                    </div>
                    <div class="col-md-6">
                        <h6><i class="bi bi-key text-success me-2"></i>2. Generate meeting ID</h6>
                        <p class="text-muted small mb-0">The system saves a unique meeting ID in the database so the consultation stays linked to one tele-visit record.</p>
                    </div>
                    <div class="col-md-6">
                        <h6><i class="bi bi-camera-video text-danger me-2"></i>3. Join the consultation room</h6>
                        <p class="text-muted small mb-0">Doctor and patient join the secure video room for live audio, video and discussion.</p>
                    </div>
                    <div class="col-md-6">
                        <h6><i class="bi bi-display text-info me-2"></i>4. Share and explain</h6>
                        <p class="text-muted small mb-0">During the session, the doctor can use screen sharing and discuss reports, symptoms and treatment plans.</p>
                    </div>
                    <div class="col-md-6">
                        <h6><i class="bi bi-journal-medical text-warning me-2"></i>5. Save clinical notes</h6>
                        <p class="text-muted small mb-0">The doctor records consultation notes, prescription details and follow-up instructions directly against the telemedicine visit.</p>
                    </div>
                    <div class="col-md-6">
                        <h6><i class="bi bi-file-earmark-arrow-up text-secondary me-2"></i>6. Upload consultation files</h6>
                        <p class="text-muted small mb-0">Reports, PDFs, prescriptions and supporting documents can be uploaded and kept with the same meeting.</p>
                    </div>
                </div>
                <div class="alert alert-info mt-4 mb-0">
                    <h6 class="alert-heading"><i class="bi bi-info-circle me-2"></i>Complete Telemedicine Flow</h6>
                    <ol class="small mb-0">
                        <li>Open telemedicine from the homepage.</li>
                        <li>Create a session with doctor and patient details.</li>
                        <li>Start the live consultation room.</li>
                        <li>Consult, prescribe and document the visit.</li>
                        <li>Store the complete record for follow-up care.</li>
                    </ol>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                <a href="telemedicine/index.php" class="btn btn-launch-tele">
                    <i class="bi bi-play-circle-fill me-2"></i>Open Telemedicine
                </a>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="payrollInfoModal" tabindex="-1" aria-labelledby="payrollInfoModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header" style="background:linear-gradient(135deg,#10b981,#0f766e);">
                <h5 class="modal-title text-white" id="payrollInfoModalLabel">
                    <i class="bi bi-cash-coin me-2"></i>How Attendance and Payroll Works
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="row g-4">
                    <div class="col-md-6">
                        <h6><i class="bi bi-fingerprint text-success me-2"></i>1. Mark attendance</h6>
                        <p class="text-muted small mb-0">Staff check-in and check-out records are saved directly in the attendance table with working hours.</p>
                    </div>
                    <div class="col-md-6">
                        <h6><i class="bi bi-calendar-check text-primary me-2"></i>2. Manage leave</h6>
                        <p class="text-muted small mb-0">Leave requests can be submitted, reviewed, approved or rejected from the same payroll dashboard.</p>
                    </div>
                    <div class="col-md-6">
                        <h6><i class="bi bi-wallet2 text-warning me-2"></i>3. Define salary structure</h6>
                        <p class="text-muted small mb-0">Basic salary, allowances and deductions are stored for each staff member with an effective date.</p>
                    </div>
                    <div class="col-md-6">
                        <h6><i class="bi bi-calculator text-danger me-2"></i>4. Calculate payroll</h6>
                        <p class="text-muted small mb-0">Monthly payroll is calculated from attendance, leave days, overtime and salary components.</p>
                    </div>
                    <div class="col-md-6">
                        <h6><i class="bi bi-check2-square text-info me-2"></i>5. Update payroll status</h6>
                        <p class="text-muted small mb-0">Generated payroll records can be marked as pending, paid or hold based on payment progress.</p>
                    </div>
                    <div class="col-md-6">
                        <h6><i class="bi bi-file-earmark-text text-secondary me-2"></i>6. View payslip</h6>
                        <p class="text-muted small mb-0">Each payroll record includes a printable payslip with salary breakdown and attendance summary.</p>
                    </div>
                </div>
                <div class="alert alert-success mt-4 mb-0">
                    <h6 class="alert-heading"><i class="bi bi-info-circle me-2"></i>Complete Payroll Flow</h6>
                    <ol class="small mb-0">
                        <li>Open payroll from the homepage.</li>
                        <li>Mark attendance or submit leave requests.</li>
                        <li>Save salary structure for staff.</li>
                        <li>Run monthly payroll calculation.</li>
                        <li>Update payment status and print payslips.</li>
                    </ol>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                <a href="payroll/index.php" class="btn btn-launch-payroll">
                    <i class="bi bi-currency-rupee me-2"></i>Open Payroll
                </a>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="pwaInfoModal" tabindex="-1" aria-labelledby="pwaInfoModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header bg-warning">
                <h5 class="modal-title" id="pwaInfoModalLabel"><i class="bi bi-phone-fill me-2"></i>How the Patient App Works</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="row g-4">
                    <div class="col-md-6"><h6><i class="bi bi-box-arrow-in-right text-success me-2"></i>1. Patient sign in</h6><p class="text-muted small">Patients log in using patient ID or mobile number with date of birth.</p></div>
                    <div class="col-md-6"><h6><i class="bi bi-calendar-event text-primary me-2"></i>2. Book appointments</h6><p class="text-muted small">Choose a doctor, appointment date, time slot and visit reason.</p></div>
                    <div class="col-md-6"><h6><i class="bi bi-receipt text-warning me-2"></i>3. Review bills</h6><p class="text-muted small">See pending and paid bills with direct printable copies.</p></div>
                    <div class="col-md-6"><h6><i class="bi bi-file-earmark-medical text-danger me-2"></i>4. Open reports</h6><p class="text-muted small">Check lab test status and download completed reports when uploaded.</p></div>
                    <div class="col-md-6"><h6><i class="bi bi-alarm text-info me-2"></i>5. Save reminders</h6><p class="text-muted small">Store medicine and follow-up reminders directly in the database.</p></div>
                    <div class="col-md-6"><h6><i class="bi bi-phone text-secondary me-2"></i>6. Install the app</h6><p class="text-muted small">Add the patient app to the home screen and reopen it like a mobile app.</p></div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                <a href="pwa/index.php" target="_blank" class="btn" style="background:linear-gradient(135deg,#ffca28,#ffb300); border:none; color:#111;"><i class="bi bi-phone-fill me-2"></i>Open PWA Now</a>
            </div>
        </div>
    </div>
</div>



<div class="modal fade" id="symptomCheckerInfoModal" tabindex="-1" aria-labelledby="symptomCheckerInfoModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header" style="background:linear-gradient(135deg,#ffd54f,#ffca28);">
                <h5 class="modal-title" id="symptomCheckerInfoModalLabel"><i class="bi bi-robot me-2"></i>How the AI Symptom Checker Works</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="row g-4">
                    <div class="col-md-6"><h6><i class="bi bi-person-vcard text-warning me-2"></i>1. Select or enter a patient</h6><p class="text-muted small mb-0">The checker supports existing patients or walk-in entries so symptom screening can start immediately.</p></div>
                    <div class="col-md-6"><h6><i class="bi bi-clipboard2-pulse text-danger me-2"></i>2. Capture symptoms and vitals</h6><p class="text-muted small mb-0">Staff enter symptoms, severity, duration and optional vitals like BP, HR, temperature and SpO2.</p></div>
                    <div class="col-md-6"><h6><i class="bi bi-cpu text-primary me-2"></i>3. Run AI scoring logic</h6><p class="text-muted small mb-0">PHP-based prediction logic estimates likely disease patterns, urgency level and confidence score.</p></div>
                    <div class="col-md-6"><h6><i class="bi bi-heart-pulse text-danger me-2"></i>4. Assess heart-risk patterns</h6><p class="text-muted small mb-0">The checker flags chest-pain, BP and pulse patterns that may need cardiac review.</p></div>
                    <div class="col-md-6"><h6><i class="bi bi-capsule-pill text-success me-2"></i>5. Suggest medicines from your pharmacy data</h6><p class="text-muted small mb-0">Drug suggestions are matched from the existing medicine bank for decision support.</p></div>
                    <div class="col-md-6"><h6><i class="bi bi-journal-check text-secondary me-2"></i>6. Save assessment history</h6><p class="text-muted small mb-0">Every symptom analysis is stored in MySQL so staff can review recent assessments and trends.</p></div>
                </div>
                <div class="alert alert-warning mt-4 mb-0">
                    <h6 class="alert-heading"><i class="bi bi-lightbulb me-2"></i>Complete Symptom Checker Flow</h6>
                    <ol class="small mb-0">
                        <li>Open the symptom checker from the homepage.</li>
                        <li>Enter patient details, symptoms and vitals.</li>
                        <li>Generate AI symptom analysis and urgency output.</li>
                        <li>Review probable conditions, heart-risk score and medicine suggestions.</li>
                        <li>Use the result as decision support before final doctor confirmation.</li>
                    </ol>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                <a href="symptom_checker/index.php" class="btn btn-launch-symptom"><i class="bi bi-stars me-2"></i>Open Symptom Checker</a>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="educationInfoModal" tabindex="-1" aria-labelledby="educationInfoModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header" style="background:linear-gradient(135deg,#ff5f9e,#ff3f7f);">
                <h5 class="modal-title text-white" id="educationInfoModalLabel"><i class="bi bi-book-half me-2"></i>How the Health Education Center Works</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="row g-4">
                    <div class="col-md-6"><h6><i class="bi bi-journal-richtext text-primary me-2"></i>1. Publish doctor-authored articles</h6><p class="text-muted small mb-0">Doctors and staff can manage evidence-based articles with categories, featured images, summaries and published status.</p></div>
                    <div class="col-md-6"><h6><i class="bi bi-youtube text-danger me-2"></i>2. Build a video library</h6><p class="text-muted small mb-0">Health videos are organized through the YouTube library so patients can learn visually from trusted content.</p></div>
                    <div class="col-md-6"><h6><i class="bi bi-search text-info me-2"></i>3. Search diseases and topics</h6><p class="text-muted small mb-0">Patients can search articles, videos and disease topics from one education portal.</p></div>
                    <div class="col-md-6"><h6><i class="bi bi-shield-check text-success me-2"></i>4. Share prevention guidance</h6><p class="text-muted small mb-0">The system supports prevention tips, wellness education and disease-specific patient guidance.</p></div>
                    <div class="col-md-6"><h6><i class="bi bi-phone text-secondary me-2"></i>5. Access on any device</h6><p class="text-muted small mb-0">Patients can open the education center from desktop or mobile to read, watch and revisit health material anytime.</p></div>
                    <div class="col-md-6"><h6><i class="bi bi-graph-up-arrow text-warning me-2"></i>6. Improve informed care</h6><p class="text-muted small mb-0">A stronger education layer helps patients understand conditions earlier and follow treatment plans more accurately.</p></div>
                </div>
                <div class="alert mt-4 mb-0" style="background:#fff1f7; border:1px solid #ffc1d9; color:#8a2048;">
                    <h6 class="alert-heading"><i class="bi bi-stars me-2"></i>Complete Education Flow</h6>
                    <ol class="small mb-0">
                        <li>Open the Health Education Center from the homepage.</li>
                        <li>Browse or search articles, videos and categories.</li>
                        <li>Read disease guides and prevention advice.</li>
                        <li>Watch video content for clearer patient understanding.</li>
                        <li>Return anytime for trusted health learning resources.</li>
                    </ol>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                <a href="education/index.php" class="btn btn-launch-education"><i class="bi bi-book me-2"></i>Open Education Center</a>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="forecastInfoModal" tabindex="-1" aria-labelledby="forecastInfoModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header" style="background:linear-gradient(135deg,#38bdf8,#0ea5e9);">
                <h5 class="modal-title text-white" id="forecastInfoModalLabel"><i class="bi bi-bar-chart-line-fill me-2"></i>How Bed Occupancy Forecasting Works</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="row g-4">
                    <div class="col-md-6"><h6><i class="bi bi-hospital text-info me-2"></i>1. Capture live occupancy</h6><p class="text-muted small mb-0">The module reads actual bed counts and occupied beds from the hospital bed inventory.</p></div>
                    <div class="col-md-6"><h6><i class="bi bi-camera2 text-primary me-2"></i>2. Store daily snapshots</h6><p class="text-muted small mb-0">Snapshots preserve occupancy, admissions pressure, discharge efficiency, staffing, outbreak level and event effects.</p></div>
                    <div class="col-md-6"><h6><i class="bi bi-graph-up-arrow text-success me-2"></i>3. Run forecasting scenarios</h6><p class="text-muted small mb-0">Regression-style scenario logic predicts ward-wise bed demand for the next 3 to 14 days.</p></div>
                    <div class="col-md-6"><h6><i class="bi bi-people text-warning me-2"></i>4. Optimize staff scheduling</h6><p class="text-muted small mb-0">Each prediction includes staffing need guidance based on forecast occupancy risk.</p></div>
                    <div class="col-md-6"><h6><i class="bi bi-exclamation-triangle text-danger me-2"></i>5. Reduce overload risk</h6><p class="text-muted small mb-0">The system flags future ICU, emergency and overall bed overload risk before overcrowding happens.</p></div>
                    <div class="col-md-6"><h6><i class="bi bi-clipboard-data text-secondary me-2"></i>6. Support expert decisions</h6><p class="text-muted small mb-0">Admins can compare scenarios, print forecast reports and use forecast outputs for data-driven capacity planning.</p></div>
                </div>
                <div class="alert alert-info mt-4 mb-0">
                    <h6 class="alert-heading"><i class="bi bi-stars me-2"></i>Impact</h6>
                    <ol class="small mb-0">
                        <li>Allocate resources better.</li>
                        <li>Reduce overcrowding and ICU overload risk.</li>
                        <li>Optimize staff scheduling.</li>
                        <li>Support data-driven healthcare management.</li>
                    </ol>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                <a href="forecast/index.php" class="btn btn-launch-forecast"><i class="bi bi-bar-chart-line me-2"></i>Open Forecasting</a>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="icuInfoModal" tabindex="-1" aria-labelledby="icuInfoModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header" style="background:linear-gradient(135deg,#111111,#2f2f2f);">
                <h5 class="modal-title text-white" id="icuInfoModalLabel"><i class="bi bi-clipboard2-pulse-fill me-2"></i>How ICU Risk Prediction Works</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="row g-4">
                    <div class="col-md-6"><h6><i class="bi bi-person-heart text-dark me-2"></i>1. Select the patient</h6><p class="text-muted small mb-0">Choose an existing patient and optionally assign the reviewing doctor for the prediction.</p></div>
                    <div class="col-md-6"><h6><i class="bi bi-heart-pulse text-secondary me-2"></i>2. Enter critical indicators</h6><p class="text-muted small mb-0">Capture BP, HR, SpO2, respiratory rate, GCS, lactate, creatinine and oxygen support.</p></div>
                    <div class="col-md-6"><h6><i class="bi bi-cpu text-dark me-2"></i>3. Run classification logic</h6><p class="text-muted small mb-0">The prediction engine computes ICU probability using weighted clinical instability and organ dysfunction signals.</p></div>
                    <div class="col-md-6"><h6><i class="bi bi-percent text-secondary me-2"></i>4. Review risk and confidence</h6><p class="text-muted small mb-0">Doctors receive a risk percentage and confidence score to judge the strength of the prediction.</p></div>
                    <div class="col-md-6"><h6><i class="bi bi-bell-fill text-dark me-2"></i>5. Trigger early alerts</h6><p class="text-muted small mb-0">High and critical predictions open early warning alerts so escalation can begin immediately.</p></div>
                    <div class="col-md-6"><h6><i class="bi bi-bar-chart-line text-secondary me-2"></i>6. Track prediction trends</h6><p class="text-muted small mb-0">The analytics view shows ICU prediction trends, confidence trends and critical counts over the last week.</p></div>
                </div>
                <div class="alert border bg-light text-dark mt-4 mb-0">
                    <h6 class="alert-heading"><i class="bi bi-exclamation-triangle me-2"></i>Clinical Outcome</h6>
                    <ol class="small mb-0">
                        <li>Predict high-risk patients earlier.</li>
                        <li>Support faster doctor decisions with confidence scoring.</li>
                        <li>Raise early alerts before full ICU deterioration.</li>
                        <li>Improve escalation timing and intervention planning.</li>
                    </ol>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                <a href="icu/index.php" class="btn btn-launch-icu"><i class="bi bi-graph-up-arrow me-2"></i>Open ICU Prediction</a>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="triageInfoModal" tabindex="-1" aria-labelledby="triageInfoModalLabel" aria-hidden="true"> 
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header" style="background:linear-gradient(135deg,#ef4444,#b91c1c);">
                <h5 class="modal-title text-white" id="triageInfoModalLabel"><i class="bi bi-activity me-2"></i>How Smart Triage Works</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="row g-4">
                    <div class="col-md-6"><h6><i class="bi bi-person text-danger me-2"></i>1. Capture registration details</h6><p class="text-muted small mb-0">At registration, the system records patient age, symptoms, vital signs and available medical history.</p></div>
                    <div class="col-md-6"><h6><i class="bi bi-heart-pulse text-primary me-2"></i>2. Analyze vital signs</h6><p class="text-muted small mb-0">Blood pressure, heart rate and SpO2 are evaluated together with symptom severity.</p></div>
                    <div class="col-md-6"><h6><i class="bi bi-clipboard2-pulse text-success me-2"></i>3. Score severity</h6><p class="text-muted small mb-0">A trained ML model calculates a severity score based on clinical risk factors and patient condition.</p></div>
                    <div class="col-md-6"><h6><i class="bi bi-diagram-3 text-warning me-2"></i>4. Assign emergency priority</h6><p class="text-muted small mb-0">The patient is inserted into the emergency queue using a priority queue so higher-risk cases move ahead first.</p></div>
                    <div class="col-md-6"><h6><i class="bi bi-bell text-info me-2"></i>5. Alert staff instantly</h6><p class="text-muted small mb-0">Front desk and emergency staff can see which patients need immediate attention without manual sorting.</p></div>
                    <div class="col-md-6"><h6><i class="bi bi-shield-check text-secondary me-2"></i>6. Improve critical response</h6><p class="text-muted small mb-0">This reduces delay for severe cases and helps ensure the most critical patients are treated first.</p></div>
                </div>
                <div class="alert alert-danger mt-4 mb-0">
                    <h6 class="alert-heading"><i class="bi bi-exclamation-triangle me-2"></i>Smart Triage Outcome</h6>
                    <ol class="small mb-0">
                        <li>Collect patient age, symptoms, history and vital signs at registration.</li>
                        <li>Run the data through the trained triage model.</li>
                        <li>Generate a severity score.</li>
                        <li>Insert the patient into the emergency queue by priority.</li>
                        <li>Ensure the most critical patients are seen first.</li>
                    </ol>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                <button type="button" class="btn btn-danger" data-bs-dismiss="modal">
                    <i class="bi bi-check-circle me-2"></i>Understood
                </button>
            </div>
        </div>
    </div>
</div>

<footer class="py-4 border-top bg-white mt-5">
    <div class="container">
        <div class="row g-4">
            <div class="col-md-5">
                <h5 class="mb-3">CHEP</h5>
                <p class="text-muted small mb-3">
                    Connected hospital operations platform built for registration, billing, pharmacy, laboratory,
                    telemedicine, predictive care and AI-assisted clinical workflows.
                </p>
                <div class="small text-muted">
                    <i class="bi bi-hospital me-2 text-primary"></i>One ecosystem for staff, doctors, patients and hospital leadership.
                </div>
            </div>
            <div class="col-md-4">
                <h6 class="mb-3">Platform Access</h6>
                <ul class="list-unstyled small">
                    <li class="mb-2"><a href="login.php" class="text-muted text-decoration-none">Staff Login</a></li>
                    <li class="mb-2"><a href="public/patient_portal.php" class="text-muted text-decoration-none">Patient Portal</a></li>
                    <li class="mb-2"><a href="telemedicine/index.php" class="text-muted text-decoration-none">Video Telemedicine</a></li>
                    <li class="mb-2"><a href="symptom_checker/index.php" class="text-muted text-decoration-none">AI Symptom Checker</a></li>
                    <li class="mb-2"><a href="all-features.php" class="text-muted text-decoration-none">All Add-on Features</a></li>
                    <li><a href="education/index.php" class="text-muted text-decoration-none">Health Education Center</a></li>
                </ul>
            </div>
            <div class="col-md-3">
                <h6 class="mb-3">Highlights</h6>
                <p class="text-muted small">
                    <i class="bi bi-check-circle text-success me-1"></i>Patient care and staff workflows<br>
                    <i class="bi bi-check-circle text-success me-1"></i>Billing, pharmacy and lab operations<br>
                    <i class="bi bi-check-circle text-success me-1"></i>Telemedicine and mobile access<br>
                    <i class="bi bi-check-circle text-success me-1"></i>Forecasting and ICU prediction<br>
                    <i class="bi bi-check-circle text-success me-1"></i>AI-assisted symptom intelligence<br>
                    <i class="bi bi-check-circle text-success me-1"></i>Scalable hospital add-on modules
                </p>
            </div>
        </div>
        <hr class="my-3">
        <div class="text-center small text-muted">&copy; <?= date('Y') ?> CHEP. All rights reserved. Built for modern hospital operations.</div>
    </div>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script>
const REACT_BASE = 'http://localhost:5173';

async function pingReactApp() {
    try {
        await fetch(REACT_BASE, { method: 'HEAD', mode: 'no-cors', cache: 'no-cache' });
    } catch {
    }
}

function setStatus(id, online) {
    const el = document.getElementById(id);
    if (!el) return;
    if (online) {
        el.className = 'react-status-pill pill-online';
        el.innerHTML = '<i class="bi bi-circle-fill" style="font-size:8px;"></i> MediConnect360 Online';
    } else {
        el.className = 'react-status-pill pill-offline';
        el.innerHTML = '<i class="bi bi-circle-fill" style="font-size:8px;"></i> App Offline - run: npm run dev:all';
    }
}

function checkReactApp(event, href) {
    const pill = document.getElementById('tele-status');
    if (pill && pill.classList.contains('pill-offline')) {
        event.preventDefault();
        if (confirm(
            'MediConnect360 (React app) does not appear to be running.\n\n' +
            'Start it with:\n   cd telemedicine-app\n   npm run dev:all\n\n' +
            'Open anyway?'
        )) {
            window.open(href, '_blank');
        }
    }
}

pingReactApp();
</script>
</body>
</html>










