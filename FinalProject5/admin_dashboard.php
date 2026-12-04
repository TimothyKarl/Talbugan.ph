<?php
session_start();
date_default_timezone_set('Asia/Manila');

// ---- connection (same as our class activities) ----
$servername="JUGADOPC\SQLEXPRESS";
$connectionOptions=[
    "Database"=>"FinalProject",
    "Uid"=>"",
    "PWD"=>"",
    "CharacterSet"=>"UTF-8",
    "ReturnDatesAsStrings"=>true,
    "TrustServerCertificate"=>true
];
$connect=sqlsrv_connect($servername,$connectionOptions);
if($connect==false){
    die(print_r(sqlsrv_errors(),true));
}

// ---- small helpers ----
// getRows = all rows of a SELECT, getRow = only the first row, runQuery = INSERT / UPDATE / DELETE
function getRows($connect,$sql,$params=[]){
    $result=sqlsrv_query($connect,$sql,$params);
    if($result==false){ die(print_r(sqlsrv_errors(),true)); }
    $list=[];
    while($row=sqlsrv_fetch_array($result,SQLSRV_FETCH_ASSOC)){ $list[]=$row; }
    return $list;
}
function getRow($connect,$sql,$params=[]){
    $list=getRows($connect,$sql,$params);
    if(count($list)>0){ return $list[0]; }
    return null;
}
function runQuery($connect,$sql,$params=[]){
    $result=sqlsrv_query($connect,$sql,$params);
    if($result==false){ die(print_r(sqlsrv_errors(),true)); }
    return $result;
}
function e($text){ return htmlspecialchars((string)$text); }            // makes text safe to show
function fTime($time){ return date('g:i A',strtotime(substr($time,0,5))); }  // 18:00:00 -> 6:00 PM
function fDate($date){ return date('D, M j, Y',strtotime($date)); }
function peso($n){ return '₱'.number_format((float)$n,2); }

if(($_SESSION['role'] ?? '')!='admin'){
    $_SESSION['msg']="Please log in as a venue admin to view that page.";
    header("Location: login.php");
    exit;
}

$a=$_SESSION['id'];
$today=date('Y-m-d');
$venues=getRow($connect,"SELECT COUNT(*) AS n FROM venueInfo WHERE adminNo=?",[$a]);
$courts=getRow($connect,"SELECT COUNT(*) AS n FROM courtInfo c JOIN venueInfo v ON v.venueID=c.venueID WHERE v.adminNo=?",[$a]);
$bookings=getRow($connect,"SELECT COUNT(*) AS n FROM bookings b JOIN courtInfo c ON c.courtID=b.courtID JOIN venueInfo v ON v.venueID=c.venueID
                           WHERE v.adminNo=? AND b.status='confirmed' AND b.bookingDate>=?",[$a,$today]);
$plays=getRow($connect,"SELECT COUNT(*) AS n FROM openPlay o JOIN courtInfo c ON c.courtID=o.courtID JOIN venueInfo v ON v.venueID=c.venueID
                        WHERE v.adminNo=? AND o.status='open' AND o.playDate>=?",[$a,$today]);

// revenue per venue = confirmed court bookings + open play slots that players joined
$rev=getRows($connect,"SELECT v.venueName,
    (SELECT COUNT(*) FROM bookings b JOIN courtInfo c ON c.courtID=b.courtID WHERE c.venueID=v.venueID AND b.status='confirmed') AS bookingCount,
    (SELECT ISNULL(SUM(b.totalPrice),0) FROM bookings b JOIN courtInfo c ON c.courtID=b.courtID WHERE c.venueID=v.venueID AND b.status='confirmed') AS courtRevenue,
    (SELECT ISNULL(SUM(j.totalPrice),0) FROM openPlayJoin j JOIN openPlay o ON o.openPlayID=j.openPlayID JOIN courtInfo c ON c.courtID=o.courtID
        WHERE c.venueID=v.venueID AND j.status='joined' AND o.status='open') AS playRevenue,
    (SELECT AVG(CAST(rating AS FLOAT)) FROM venueReview r WHERE r.venueID=v.venueID) AS avgRating,
    (SELECT COUNT(*) FROM venueReview r WHERE r.venueID=v.venueID) AS reviewCount
    FROM venueInfo v WHERE v.adminNo=? ORDER BY v.venueName",[$a]);
$totalRevenue=0;
foreach($rev as $r){ $totalRevenue=$totalRevenue+$r['courtRevenue']+$r['playRevenue']; }
?>
<!DOCTYPE html>
<html lang="en" data-bs-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard | Talbugan.ph</title>
    <link rel="icon" href="images/favicon.png">
    <link href="https://fonts.googleapis.com/css2?family=Cherry+Bomb+One&family=Poppins:wght@600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
</head>
<body>
<nav class="navbar navbar-expand-lg bg-body-tertiary border-bottom sticky-top px-3">
    <a class="navbar-brand me-4" href="index.php"><img class="brand-logo" src="images/logo.png" alt="logo"><span class="brand">Talbugan</span><span class="brand-ph">.ph</span></a>
    <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#mainNav" aria-controls="mainNav" aria-expanded="false" aria-label="Toggle navigation">
        <span class="navbar-toggler-icon"></span>
    </button>
    <div class="collapse navbar-collapse" id="mainNav">
<?php if(!isset($_SESSION['role'])){ ?>
        <ul class="navbar-nav me-auto">
            <li class="nav-item"><a class="nav-link" href="index.php">Home</a></li>
            <li class="nav-item"><a class="nav-link" href="venues.php">Venues</a></li>
            <li class="nav-item"><a class="nav-link" href="openplay.php">Open Play</a></li>
        </ul>
        <ul class="navbar-nav align-items-lg-center">
            <li class="nav-item"><a class="nav-link" href="login.php">Login</a></li>
            <li class="nav-item ms-lg-2"><a class="btn btn-success btn-sm" href="register.php">Register</a></li>
        </ul>
<?php } elseif($_SESSION['role']=='player'){ ?>
        <ul class="navbar-nav me-auto">
            <li class="nav-item"><a class="nav-link" href="index.php">Home</a></li>
            <li class="nav-item"><a class="nav-link" href="venues.php">Venues</a></li>
            <li class="nav-item"><a class="nav-link" href="openplay.php">Open Play</a></li>
            <li class="nav-item"><a class="nav-link" href="dashboard.php">My Dashboard</a></li>
        </ul>
        <ul class="navbar-nav">
            <li class="nav-item"><a class="nav-link" href="profile.php">Profile (<?= e($_SESSION['name']) ?>)</a></li>
            <li class="nav-item"><a class="nav-link" href="logout.php">Logout</a></li>
        </ul>
<?php } else { ?>
        <ul class="navbar-nav me-auto">
            <li class="nav-item"><a class="nav-link" href="admin_dashboard.php">Dashboard</a></li>
            <li class="nav-item"><a class="nav-link" href="admin_venues.php">My Venues</a></li>
            <li class="nav-item"><a class="nav-link" href="admin_openplay.php">Open Play</a></li>
            <li class="nav-item"><a class="nav-link" href="admin_blocks.php">Blocked Times</a></li>
            <li class="nav-item"><a class="nav-link" href="admin_bookings.php">Bookings</a></li>
        </ul>
        <ul class="navbar-nav">
            <li class="nav-item"><a class="nav-link" href="profile.php">Profile (<?= e($_SESSION['name']) ?>)</a></li>
            <li class="nav-item"><a class="nav-link" href="logout.php">Logout</a></li>
        </ul>
<?php } ?>
    </div>
</nav>
<?php if(isset($_SESSION['msg'])){ echo "<div class='container pt-3'><div class='alert alert-success mb-0'>".e($_SESSION['msg'])."</div></div>"; unset($_SESSION['msg']); } ?>
<main class="container py-4">

<h1>Hello, <?= e($_SESSION['name']) ?>!</h1>

<div class="row row-cols-2 row-cols-md-4 g-3 mb-3">
    <div class="card card-body mb-3"><span class="big"><?= $venues['n'] ?></span>Venues</div>
    <div class="card card-body mb-3"><span class="big"><?= $courts['n'] ?></span>Courts</div>
    <div class="card card-body mb-3"><span class="big"><?= $bookings['n'] ?></span>Upcoming bookings</div>
    <div class="card card-body mb-3"><span class="big"><?= $plays['n'] ?></span>Upcoming open plays</div>
</div>

<?php if($venues['n']==0){ ?>
    <div class="card card-body mb-3"><h2>Get started</h2>
    <p>You don't have a venue yet. Add one so players can find and book it.</p>
    <a class="btn btn-success" href="admin_venues.php">Add your first venue</a></div>
<?php } else { ?>
    <p>
        <a class="btn btn-outline-light" href="admin_venues.php">Manage venues &amp; courts</a>
        <a class="btn btn-outline-light" href="admin_openplay.php">Open play sessions</a>
        <a class="btn btn-outline-light" href="admin_blocks.php">Block out hours</a>
        <a class="btn btn-outline-light" href="admin_bookings.php">All bookings</a>
    </p>
    <h2>Revenue summary</h2>
    <div class="card card-body mb-3"><span class="big"><?= peso($totalRevenue) ?></span>Total from court bookings and open play (cancelled ones not counted)</div>
    <table class="table align-middle">
        <tr><th>Venue</th><th>Bookings</th><th>Court revenue</th><th>Open play revenue</th><th>Total</th><th>Rating</th></tr>
        <?php foreach($rev as $r){ ?>
        <tr>
            <td><?= e($r['venueName']) ?></td>
            <td><?= $r['bookingCount'] ?></td>
            <td><?= peso($r['courtRevenue']) ?></td>
            <td><?= peso($r['playRevenue']) ?></td>
            <td><strong><?= peso($r['courtRevenue']+$r['playRevenue']) ?></strong></td>
            <td><?= $r['reviewCount']>0 ? '<span class="text-warning fw-bold">★ '.number_format($r['avgRating'],1).'</span> ('.$r['reviewCount'].')' : 'No reviews' ?></td>
        </tr>
        <?php } ?>
    </table>
<?php } ?>
</main>
<footer class="text-center py-4 border-top mt-5 text-secondary">
    <p class="tagline">Talbugan Tayo!</p>
    <p>Talbugan.ph &middot; Court rentals and open play</p>
</footer>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
