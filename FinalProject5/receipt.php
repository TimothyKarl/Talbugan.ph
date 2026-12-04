<?php
session_start();
date_default_timezone_set('Asia/Manila');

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

if(($_SESSION['role'] ?? '')!='player'){ header("Location: login.php"); exit; }
$type=($_GET['type'] ?? '')=='join' ? 'join' : 'booking';
$id=(int)($_GET['id'] ?? 0);

if($type=='booking'){
    $r=getRow($connect,"SELECT b.bookingID AS no,b.bookingDate AS d,b.startTime,b.endTime,b.totalPrice,b.status,b.createdDate,
            c.courtName,c.hourlyRate,v.venueName,v.location,p.firstName,p.lastName,p.username
            FROM bookings b JOIN courtInfo c ON c.courtID=b.courtID JOIN venueInfo v ON v.venueID=c.venueID
            JOIN playerAccount p ON p.playerNo=b.playerNo WHERE b.bookingID=? AND b.playerNo=?",[$id,$_SESSION['id']]);
    $prefix="B";
} else {
    $r=getRow($connect,"SELECT j.joinID AS no,o.playDate AS d,o.startTime,o.endTime,j.totalPrice,j.status,j.joinedDate AS createdDate,
            j.slotsReserved,o.pricePerSlot,o.title,c.courtName,v.venueName,v.location,p.firstName,p.lastName,p.username
            FROM openPlayJoin j JOIN openPlay o ON o.openPlayID=j.openPlayID JOIN courtInfo c ON c.courtID=o.courtID
            JOIN venueInfo v ON v.venueID=c.venueID JOIN playerAccount p ON p.playerNo=j.playerNo
            WHERE j.joinID=? AND j.playerNo=?",[$id,$_SESSION['id']]);
    $prefix="OP";
}
if(!$r){ $_SESSION['msg']="Receipt not found."; header("Location: dashboard.php"); exit; }
?>
<!DOCTYPE html>
<html lang="en" data-bs-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Receipt | Talbugan.ph</title>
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

<div class="receipt">
    <h1>Talbugan.ph</h1>
    <p class="text-center">Receipt <?= $prefix ?>-<?= str_pad($r['no'],6,'0',STR_PAD_LEFT) ?></p>
    <table>
        <tr><td>Name</td><td><?= e($r['firstName']." ".$r['lastName']) ?> (<?= e($r['username']) ?>)</td></tr>
        <tr><td>Venue</td><td><?= e($r['venueName']) ?></td></tr>
        <tr><td>Location</td><td><?= e($r['location']) ?></td></tr>
        <tr><td>Court</td><td><?= e($r['courtName']) ?></td></tr>
        <?php if($type=='join'){ ?>
            <tr><td>Open play</td><td><?= e($r['title']) ?></td></tr>
        <?php } ?>
        <tr><td>Date</td><td><?= fDate($r['d']) ?></td></tr>
        <tr><td>Time</td><td><?= fTime($r['startTime']) ?> to <?= fTime($r['endTime']) ?></td></tr>
        <?php if($type=='join'){ ?>
            <tr><td>Slots</td><td><?= $r['slotsReserved'] ?> x <?= peso($r['pricePerSlot']) ?></td></tr>
        <?php } else { ?>
            <tr><td>Rate</td><td><?= peso($r['hourlyRate']) ?> per hour</td></tr>
        <?php } ?>
        <tr><td>Status</td><td><?= e(ucfirst($r['status'])) ?></td></tr>
        <tr><td>Made on</td><td><?= date('M j, Y g:i A',strtotime($r['createdDate'])) ?></td></tr>
        <tr class="total"><td>Total</td><td><?= peso($r['totalPrice']) ?></td></tr>
    </table>
</div>
<p class="text-center noprint"><a href="dashboard.php">&larr; Back to dashboard</a> · <span class="text-secondary">Press Ctrl + P to print or save as PDF</span></p>
</main>
<footer class="text-center py-4 border-top mt-5 text-secondary">
    <p class="tagline">Talbugan Tayo!</p>
    <p>Talbugan.ph &middot; Court rentals and open play</p>
</footer>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
