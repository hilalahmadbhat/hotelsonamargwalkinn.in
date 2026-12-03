<?php
/**
 * Admin Inquiries Dashboard & CSV Exporter
 * Hotel Sonamarg Walk Inn
 */

declare(strict_types=1);

session_start();
define('HOTEL_BACKEND', true);

$config = require __DIR__ . '/config.php';
require_once __DIR__ . '/Database.php';

use Hotel\Database;

$adminPin = (string)($config['admin']['pin'] ?? 'walkinn2026');
$dbPath = $config['database']['file'] ?? (__DIR__ . '/../data/enquiries.sqlite');
$db = new Database($dbPath);

// Handle Logout
if (isset($_GET['action']) && $_GET['action'] === 'logout') {
    unset($_SESSION['admin_auth']);
    header('Location: enquiries.php');
    exit;
}

// Handle Login
$loginError = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['login_pin'])) {
    if (trim($_POST['login_pin']) === $adminPin) {
        $_SESSION['admin_auth'] = true;
        header('Location: enquiries.php');
        exit;
    } else {
        $loginError = 'Invalid Security PIN. Please try again.';
    }
}

// Authentication Check
$isLoggedIn = !empty($_SESSION['admin_auth']);

// Handle CSV Export
if ($isLoggedIn && isset($_GET['action']) && $_GET['action'] === 'export_csv') {
    $csv = $db->exportCsv();
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="Sonamarg_Walk_Inn_Enquiries_' . date('Y-m-d') . '.csv"');
    echo $csv;
    exit;
}

// Handle Status Update
if ($isLoggedIn && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_status_id'], $_POST['new_status'])) {
    $id = (int)$_POST['update_status_id'];
    $status = trim((string)$_POST['new_status']);
    $db->updateStatus($id, $status);
    header('Location: enquiries.php?filter=' . urlencode($_GET['filter'] ?? ''));
    exit;
}

// Data Fetching
$currentFilter = $_GET['filter'] ?? null;
if (!in_array($currentFilter, ['new', 'contacted', 'confirmed', 'cancelled'], true)) {
    $currentFilter = null;
}

$totalCount = $db->getTotalCount();
$newCount = $db->getTotalCount('new');
$contactedCount = $db->getTotalCount('contacted');
$confirmedCount = $db->getTotalCount('confirmed');
$enquiries = $isLoggedIn ? $db->getEnquiries(100, 0, $currentFilter) : [];
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Reservation Enquiries &bull; Hotel Sonamarg Walk Inn</title>
  <link rel="icon" type="image/png" href="../images/logo.png">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
  <style>
    :root {
      --color-primary: #0B4D26;
      --color-primary-dark: #07351A;
      --color-gold: #966914;
    }
    body {
      background-color: #F4F7F5;
      font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
      color: #0D2617;
    }
    .navbar-admin {
      background-color: var(--color-primary-dark);
      border-bottom: 2px solid #D8BE8A;
    }
    .stat-card {
      background: #FFFFFF;
      border: 1px solid #DEEAE1;
      border-radius: 8px;
      padding: 1.25rem;
      box-shadow: 0 2px 8px rgba(7, 53, 26, 0.04);
    }
    .table-container {
      background: #FFFFFF;
      border: 1px solid #DEEAE1;
      border-radius: 8px;
      overflow: hidden;
      box-shadow: 0 4px 14px rgba(7, 53, 26, 0.05);
    }
    .badge-new { background-color: #EBF5EF; color: #0B4D26; font-weight: 600; }
    .badge-contacted { background-color: #FFF8E1; color: #B78103; font-weight: 600; }
    .badge-confirmed { background-color: #E8F5E9; color: #2E7D32; font-weight: 600; }
    .badge-cancelled { background-color: #FFEBEE; color: #C62828; font-weight: 600; }
    .btn-brand-green { background-color: var(--color-primary); color: #FFFFFF; }
    .btn-brand-green:hover { background-color: var(--color-primary-dark); color: #FFFFFF; }
  </style>
</head>
<body>

  <!-- Top Navbar -->
  <nav class="navbar navbar-dark navbar-admin px-3 py-2">
    <div class="container-fluid">
      <a class="navbar-brand d-flex align-items-center gap-2" href="enquiries.php">
        <img src="../images/logo.png" alt="Logo" style="height: 38px; border-radius: 4px;">
        <span class="fs-6 fw-bold text-white font-serif">Sonamarg Walk Inn &bull; Reservation Desk</span>
      </a>
      <div class="d-flex align-items-center gap-2">
        <a href="../index.html" class="btn btn-outline-light btn-sm"><i class="bi bi-box-arrow-up-right me-1"></i> Visit Website</a>
        <?php if ($isLoggedIn): ?>
          <a href="enquiries.php?action=logout" class="btn btn-outline-warning btn-sm"><i class="bi bi-box-arrow-right me-1"></i> Logout</a>
        <?php endif; ?>
      </div>
    </div>
  </nav>

  <div class="container-fluid py-4 px-lg-4">

    <?php if (!$isLoggedIn): ?>
      <!-- PIN Login Screen -->
      <div class="row justify-content-center pt-5">
        <div class="col-md-5 col-lg-4">
          <div class="card border-0 shadow-lg rounded-4 overflow-hidden">
            <div class="p-4 text-center text-white" style="background-color: var(--color-primary-dark);">
              <i class="bi bi-shield-lock fs-1 text-warning d-block mb-2"></i>
              <h2 class="fs-4 font-serif mb-1">Reservation Inquiries</h2>
              <p class="small text-light mb-0">Enter your 24/7 front desk security PIN</p>
            </div>
            <div class="card-body p-4 bg-white">
              <?php if (!empty($loginError)): ?>
                <div class="alert alert-danger py-2 small"><?= htmlspecialchars($loginError) ?></div>
              <?php endif; ?>
              <form method="POST">
                <div class="mb-3">
                  <label class="form-label small fw-bold">Desk PIN Code</label>
                  <input type="password" name="login_pin" class="form-control form-control-lg text-center" placeholder="&bull;&bull;&bull;&bull;&bull;&bull;" required autofocus>
                  <span class="text-muted small d-block mt-1">Default PIN: <code>walkinn2026</code> (Configurable in config.php)</span>
                </div>
                <button type="submit" class="btn btn-brand-green w-100 py-2">
                  <i class="bi bi-unlock-fill me-1"></i> Access Inquiries
                </button>
              </form>
            </div>
          </div>
        </div>
      </div>

    <?php else: ?>
      <!-- Main Dashboard -->
      
      <!-- Statistics Ribbon -->
      <div class="row g-3 mb-4">
        <div class="col-md-3 col-sm-6">
          <div class="stat-card d-flex justify-content-between align-items-center">
            <div>
              <span class="small text-muted d-block mb-1">Total Enquiries</span>
              <h3 class="fs-3 fw-bold mb-0 text-dark"><?= $totalCount ?></h3>
            </div>
            <span class="badge bg-light text-dark border p-2 rounded-3 fs-5"><i class="bi bi-inbox-fill"></i></span>
          </div>
        </div>
        <div class="col-md-3 col-sm-6">
          <div class="stat-card d-flex justify-content-between align-items-center">
            <div>
              <span class="small text-muted d-block mb-1">New & Pending</span>
              <h3 class="fs-3 fw-bold mb-0 text-success"><?= $newCount ?></h3>
            </div>
            <span class="badge bg-success-subtle text-success p-2 rounded-3 fs-5"><i class="bi bi-bell-fill"></i></span>
          </div>
        </div>
        <div class="col-md-3 col-sm-6">
          <div class="stat-card d-flex justify-content-between align-items-center">
            <div>
              <span class="small text-muted d-block mb-1">Contacted / In Progress</span>
              <h3 class="fs-3 fw-bold mb-0 text-warning"><?= $contactedCount ?></h3>
            </div>
            <span class="badge bg-warning-subtle text-warning p-2 rounded-3 fs-5"><i class="bi bi-chat-dots-fill"></i></span>
          </div>
        </div>
        <div class="col-md-3 col-sm-6">
          <div class="stat-card d-flex justify-content-between align-items-center">
            <div>
              <span class="small text-muted d-block mb-1">Confirmed Bookings</span>
              <h3 class="fs-3 fw-bold mb-0 text-primary"><?= $confirmedCount ?></h3>
            </div>
            <span class="badge bg-primary-subtle text-primary p-2 rounded-3 fs-5"><i class="bi bi-check-circle-fill"></i></span>
          </div>
        </div>
      </div>

      <!-- Action Bar -->
      <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3">
        <div class="d-flex flex-wrap align-items-center gap-2">
          <span class="fw-bold small text-muted">Filter:</span>
          <a href="enquiries.php" class="btn btn-sm <?= empty($currentFilter) ? 'btn-dark' : 'btn-outline-secondary' ?>">All (<?= $totalCount ?>)</a>
          <a href="enquiries.php?filter=new" class="btn btn-sm <?= $currentFilter === 'new' ? 'btn-success' : 'btn-outline-success' ?>">New (<?= $newCount ?>)</a>
          <a href="enquiries.php?filter=contacted" class="btn btn-sm <?= $currentFilter === 'contacted' ? 'btn-warning' : 'btn-outline-warning' ?>">Contacted (<?= $contactedCount ?>)</a>
          <a href="enquiries.php?filter=confirmed" class="btn btn-sm <?= $currentFilter === 'confirmed' ? 'btn-primary' : 'btn-outline-primary' ?>">Confirmed (<?= $confirmedCount ?>)</a>
        </div>
        <div>
          <a href="enquiries.php?action=export_csv" class="btn btn-outline-success btn-sm">
            <i class="bi bi-file-earmark-excel me-1"></i> Export to Excel / CSV
          </a>
        </div>
      </div>

      <!-- Inquiries Table -->
      <div class="table-container">
        <div class="table-responsive">
          <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
              <tr>
                <th style="width: 60px;">ID</th>
                <th>Received</th>
                <th>Guest Details</th>
                <th>Room / Excursion</th>
                <th>Dates</th>
                <th>Guests</th>
                <th>Notes / Requests</th>
                <th>Status</th>
                <th>Quick Actions</th>
              </tr>
            </thead>
            <tbody>
              <?php if (empty($enquiries)): ?>
                <tr>
                  <td colspan="9" class="text-center py-5 text-muted">
                    <i class="bi bi-inbox fs-1 d-block mb-2 text-secondary"></i>
                    No enquiries recorded yet for this filter.
                  </td>
                </tr>
              <?php else: ?>
                <?php foreach ($enquiries as $row): 
                  $cleanPhone = preg_replace('/[^0-9]/', '', (string)$row['phone']);
                ?>
                  <tr>
                    <td class="fw-bold text-muted">#<?= $row['id'] ?></td>
                    <td class="small text-muted" style="white-space: nowrap;">
                      <?= date('d M Y', strtotime($row['created_at'])) ?><br>
                      <span class="text-secondary"><?= date('h:i A', strtotime($row['created_at'])) ?></span>
                    </td>
                    <td>
                      <strong class="d-block text-dark"><?= htmlspecialchars($row['guest_name']) ?></strong>
                      <div class="small mt-1">
                        <a href="tel:<?= $cleanPhone ?>" class="text-dark me-2"><i class="bi bi-telephone text-success me-1"></i><?= htmlspecialchars($row['phone']) ?></a>
                        <?php if (!empty($row['email'])): ?>
                          <span class="text-muted d-block mt-1"><i class="bi bi-envelope text-secondary me-1"></i><?= htmlspecialchars($row['email']) ?></span>
                        <?php endif; ?>
                      </div>
                    </td>
                    <td>
                      <span class="badge bg-light text-dark border">
                        <?= htmlspecialchars($row['room_type'] ?: 'Direct Inquiry') ?>
                      </span>
                      <span class="small d-block text-muted mt-1">Source: <?= htmlspecialchars($row['form_type']) ?></span>
                    </td>
                    <td class="small">
                      <?php if (!empty($row['checkin_date'])): ?>
                        <span class="fw-semibold"><?= htmlspecialchars($row['checkin_date']) ?></span> to<br>
                        <span class="fw-semibold"><?= htmlspecialchars($row['checkout_date'] ?: 'N/A') ?></span>
                      <?php else: ?>
                        <span class="text-muted">General</span>
                      <?php endif; ?>
                    </td>
                    <td class="small">
                      <?= htmlspecialchars($row['guests_count'] ?: ($row['adults_count'] . ' Adults')) ?>
                    </td>
                    <td class="small" style="max-width: 200px;">
                      <?= htmlspecialchars($row['special_requests'] ?: '—') ?>
                    </td>
                    <td>
                      <form method="POST" class="d-inline">
                        <input type="hidden" name="update_status_id" value="<?= $row['id'] ?>">
                        <select name="new_status" class="form-select form-select-sm badge-<?= $row['status'] ?>" onchange="this.form.submit()">
                          <option value="new" <?= $row['status'] === 'new' ? 'selected' : '' ?>>New</option>
                          <option value="contacted" <?= $row['status'] === 'contacted' ? 'selected' : '' ?>>Contacted</option>
                          <option value="confirmed" <?= $row['status'] === 'confirmed' ? 'selected' : '' ?>>Confirmed</option>
                          <option value="cancelled" <?= $row['status'] === 'cancelled' ? 'selected' : '' ?>>Cancelled</option>
                        </select>
                      </form>
                    </td>
                    <td>
                      <div class="btn-group btn-group-sm">
                        <a href="https://wa.me/<?= $cleanPhone ?>" target="_blank" class="btn btn-success" title="Chat on WhatsApp">
                          <i class="bi bi-whatsapp"></i>
                        </a>
                        <a href="tel:<?= $cleanPhone ?>" class="btn btn-outline-secondary" title="Call Guest">
                          <i class="bi bi-telephone"></i>
                        </a>
                      </div>
                    </td>
                  </tr>
                <?php endforeach; ?>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>
    <?php endif; ?>

  </div>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
