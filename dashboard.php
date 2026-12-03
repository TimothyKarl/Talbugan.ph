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
$today=date('Y-m-d');

// cancel an upcoming booking
if($_SERVER['REQUEST_METHOD']=='POST'){
    runQuery($connect,"UPDATE bookings SET status='cancelled' WHERE bookingID=? AND playerNo=? AND status='confirmed' AND bookingDate>=?",
             [(int)$_POST['id'],$_SESSION['id'],$today]);
    $_SESSION['msg']="Booking cancelled.";
    header("Location: dashboard.php");
    exit;
}

$bookings=getRows($connect,"SELECT b.bookingID,b.bookingDate,b.startTime,b.endTime,b.totalPrice,b.status,c.courtName,v.venueName
        FROM bookings b JOIN courtInfo c ON c.courtID=b.courtID JOIN venueInfo v ON v.venueID=c.venueID
        WHERE b.playerNo=? ORDER BY b.bookingDate DESC,b.startTime DESC",[$_SESSION['id']]);
$joins=getRows($connect,"SELECT j.joinID,j.openPlayID,j.slotsReserved,j.totalPrice,j.status AS joinStatus,o.status AS playStatus,
        o.title,o.playDate,o.startTime,o.endTime,c.courtName,v.venueName
        FROM openPlayJoin j JOIN openPlay o ON o.openPlayID=j.openPlayID
        JOIN courtInfo c ON c.courtID=o.courtID JOIN venueInfo v ON v.venueID=c.venueID
        WHERE j.playerNo=? ORDER BY o.playDate DESC,o.startTime DESC",[$_SESSION['id']]);
?>
<!DOCTYPE html>
<html lang="en" data-bs-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Dashboard | Talbugan.ph</title>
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
<p><a class="btn btn-success" href="venues.php">Book a court</a> <a class="btn btn-outline-light" href="openplay.php">Find open play</a></p>

<h2>My court bookings</h2>
<?php if(count($bookings)==0){ ?><p class="text-secondary">No bookings yet.</p><?php } else { ?>
<table class="table align-middle">
    <tr><th>Date</th><th>Time</th><th>Venue</th><th>Court</th><th>Total</th><th>Status</th><th></th></tr>
    <?php foreach($bookings as $b){
        $upcoming=($b['status']=='confirmed' && $b['bookingDate']>=$today); ?>
    <tr>
        <td><?= fDate($b['bookingDate']) ?></td>
        <td><?= fTime($b['startTime']) ?> to <?= fTime($b['endTime']) ?></td>
        <td><?= e($b['venueName']) ?></td>
        <td><?= e($b['courtName']) ?></td>
        <td><?= peso($b['totalPrice']) ?></td>
        <td><span class="badge <?= $b['status']=='cancelled' ? 'text-bg-danger' : 'text-bg-success' ?>"><?= $b['status']=='cancelled' ? 'Cancelled' : ($upcoming ? 'Upcoming' : 'Completed') ?></span></td>
        <td>
            <a class="btn btn-outline-light btn-sm" href="receipt.php?type=booking&id=<?= $b['bookingID'] ?>">Receipt</a>
            <?php if($upcoming){ ?>
            <form action="dashboard.php" method="POST" class="d-inline">
                <input type="hidden" name="id" value="<?= $b['bookingID'] ?>">
                <button type="submit" class="btn btn-danger btn-sm">Cancel</button>
            </form>
            <?php } ?>
        </td>
    </tr>
    <?php } ?>
</table>
<?php } ?>

<h2>My open play</h2>
<?php if(count($joins)==0){ ?><p class="text-secondary">You haven't joined any open play yet.</p><?php } else { ?>
<table class="table align-middle">
    <tr><th>Date</th><th>Time</th><th>Session</th><th>Venue</th><th>Slots</th><th>Total</th><th>Status</th><th></th></tr>
    <?php foreach($joins as $j){
        $upcoming=($j['joinStatus']=='joined' && $j['playStatus']=='open' && $j['playDate']>=$today);
        $bad=($j['joinStatus']=='left' || $j['playStatus']=='cancelled'); ?>
    <tr>
        <td><?= fDate($j['playDate']) ?></td>
        <td><?= fTime($j['startTime']) ?> to <?= fTime($j['endTime']) ?></td>
        <td><?= e($j['title']) ?></td>
        <td><?= e($j['venueName']) ?> · <?= e($j['courtName']) ?></td>
        <td><?= $j['slotsReserved'] ?></td>
        <td><?= peso($j['totalPrice']) ?></td>
        <td><span class="badge <?= $bad ? 'text-bg-danger' : 'text-bg-success' ?>"><?= $j['playStatus']=='cancelled' ? 'Session cancelled' : ($j['joinStatus']=='left' ? 'Left' : ($upcoming ? 'Upcoming' : 'Completed')) ?></span></td>
        <td>
            <a class="btn btn-outline-light btn-sm" href="receipt.php?type=join&id=<?= $j['joinID'] ?>">Receipt</a>
            <?php if($upcoming){ ?>
            <form action="openplay.php" method="POST" class="d-inline">
                <input type="hidden" name="action" value="leave">
                <input type="hidden" name="id" value="<?= $j['openPlayID'] ?>">
                <input type="hidden" name="back" value="dashboard">
                <button type="submit" class="btn btn-danger btn-sm">Leave</button>
            </form>
            <?php } ?>
        </td>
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
