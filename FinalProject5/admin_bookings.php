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

if(($_SESSION['role'] ?? '')!='admin'){
    $_SESSION['msg']="Please log in as a venue admin to view that page.";
    header("Location: login.php");
    exit;
}

$today=date('Y-m-d');
if($_SERVER['REQUEST_METHOD']=='POST'){
    runQuery($connect,"UPDATE b SET b.status='cancelled' FROM bookings b JOIN courtInfo c ON c.courtID=b.courtID JOIN venueInfo v ON v.venueID=c.venueID
                       WHERE b.bookingID=? AND v.adminNo=? AND b.status='confirmed' AND b.bookingDate>=?",[(int)$_POST['id'],$_SESSION['id'],$today]);
    $_SESSION['msg']="Booking cancelled. The hours are free again.";
    header("Location: admin_bookings.php");
    exit;
}
$rows=getRows($connect,"SELECT b.bookingID,b.bookingDate,b.startTime,b.endTime,b.totalPrice,b.status,c.courtName,v.venueName,p.firstName,p.lastName,p.username
        FROM bookings b JOIN courtInfo c ON c.courtID=b.courtID JOIN venueInfo v ON v.venueID=c.venueID
        JOIN playerAccount p ON p.playerNo=b.playerNo
        WHERE v.adminNo=? ORDER BY b.bookingDate DESC,b.startTime DESC",[$_SESSION['id']]);
?>
<!DOCTYPE html>
<html lang="en" data-bs-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bookings | Talbugan.ph</title>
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

<h1>Bookings</h1>
<?php if(count($rows)==0){ ?><p class="text-secondary">No bookings yet.</p><?php } else { ?>
<table class="table align-middle">
    <tr><th>#</th><th>Date</th><th>Time</th><th>Venue · Court</th><th>Player</th><th>Total</th><th>Status</th><th></th></tr>
    <?php foreach($rows as $b){
        $upcoming=($b['status']=='confirmed' && $b['bookingDate']>=$today); ?>
    <tr>
        <td>B-<?= str_pad($b['bookingID'],6,'0',STR_PAD_LEFT) ?></td>
        <td><?= fDate($b['bookingDate']) ?></td>
        <td><?= fTime($b['startTime']) ?> to <?= fTime($b['endTime']) ?></td>
        <td><?= e($b['venueName']." · ".$b['courtName']) ?></td>
        <td><?= e($b['firstName']." ".$b['lastName']) ?> (<?= e($b['username']) ?>)</td>
        <td><?= peso($b['totalPrice']) ?></td>
        <td><span class="badge <?= $b['status']=='cancelled' ? 'text-bg-danger' : 'text-bg-success' ?>"><?= $b['status']=='cancelled' ? 'Cancelled' : ($upcoming ? 'Upcoming' : 'Completed') ?></span></td>
        <td>
            <?php if($upcoming){ ?>
            <form action="admin_bookings.php" method="POST">
                <input type="hidden" name="id" value="<?= $b['bookingID'] ?>">
                <button type="submit" class="btn btn-danger btn-sm">Cancel</button>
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
