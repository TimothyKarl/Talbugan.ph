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

// is the court free on that date from $start to $end ("HH:MM")?
// it is busy if there is a confirmed booking, a blocked time or an open play session
function isCourtFree($connect,$courtID,$date,$start,$end){
    $sql="SELECT COUNT(*) AS n FROM (
            SELECT startTime,endTime FROM bookings WHERE courtID=? AND bookingDate=? AND status='confirmed'
            UNION ALL
            SELECT startTime,endTime FROM courtBlock WHERE courtID=? AND blockDate=?
            UNION ALL
            SELECT startTime,endTime FROM openPlay WHERE courtID=? AND playDate=? AND status='open'
          ) busy
          WHERE busy.startTime < CAST(? AS time) AND busy.endTime > CAST(? AS time)";
    $r=getRow($connect,$sql,[$courtID,$date,$courtID,$date,$courtID,$date,$end,$start]);
    return $r['n']==0;
}

if(($_SESSION['role'] ?? '')!='player'){
    $_SESSION['msg']="Log in as a player to book a court.";
    header("Location: login.php");
    exit;
}
$courtID=(int)($_REQUEST['court'] ?? 0);
$court=getRow($connect,"SELECT c.courtID,c.courtName,c.hourlyRate,c.venueID,v.venueName,v.location
                        FROM courtInfo c JOIN venueInfo v ON v.venueID=c.venueID WHERE c.courtID=?",[$courtID]);
if(!$court){ $_SESSION['msg']="Court not found."; header("Location: venues.php"); exit; }
$courts=getRows($connect,"SELECT courtID,courtName FROM courtInfo WHERE venueID=? ORDER BY courtID",[$court['venueID']]);

$today=date('Y-m-d');
$date=$_REQUEST['date'] ?? $today;
if(date('Y-m-d',strtotime($date))!=$date || $date<$today){ $date=$today; }
$start=(int)($_REQUEST['start'] ?? 18);
$hours=(int)($_REQUEST['hours'] ?? 1);
$error="";

// the "Book now" button
if($_SERVER['REQUEST_METHOD']=='POST' && $_POST['action']=='book'){
    $startStr=sprintf('%02d:00',$start);
    $endStr=sprintf('%02d:00',$start+$hours);
    if($start<6 || $hours<1 || $hours>4 || $start+$hours>22){
        $error="Please pick a start time between 6 AM and 10 PM, for 1 to 4 hours.";
    } elseif($date==$today && $start<=(int)date('G')){
        $error="That time has already passed today.";
    } elseif(!isCourtFree($connect,$courtID,$date,$startStr,$endStr)){
        $error="Sorry, that court is not available at that time. See the taken times below.";
    } else {
        $total=$hours*$court['hourlyRate'];
        runQuery($connect,"INSERT INTO bookings (playerNo,courtID,bookingDate,startTime,endTime,totalPrice) VALUES (?,?,?,?,?,?)",
                 [$_SESSION['id'],$courtID,$date,$startStr,$endStr,$total]);
        $row=getRow($connect,"SELECT MAX(bookingID) AS id FROM bookings WHERE playerNo=?",[$_SESSION['id']]);
        $_SESSION['msg']="Booking confirmed! Here is your receipt.";
        header("Location: receipt.php?type=booking&id=".$row['id']);
        exit;
    }
}

// times already taken on this court and date
$busy=getRows($connect,"SELECT * FROM (
        SELECT startTime,endTime,'Booked' AS what FROM bookings WHERE courtID=? AND bookingDate=? AND status='confirmed'
        UNION ALL SELECT startTime,endTime,'Blocked by venue' FROM courtBlock WHERE courtID=? AND blockDate=?
        UNION ALL SELECT startTime,endTime,'Open play' FROM openPlay WHERE courtID=? AND playDate=? AND status='open'
    ) x ORDER BY startTime",[$courtID,$date,$courtID,$date,$courtID,$date]);
?>
<!DOCTYPE html>
<html lang="en" data-bs-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Book a court | Talbugan.ph</title>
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

<h1>Book: <?= e($court['courtName']) ?></h1>
<p class="text-secondary"><?= e($court['venueName']) ?> · <?= e($court['location']) ?> · <?= peso($court['hourlyRate']) ?> per hour</p>
<?php if($error!=""){ echo "<div class='alert alert-danger'>".e($error)."</div>"; } ?>

<form action="book.php" method="POST" class="formbox card card-body mb-3">
    <fieldset><legend>Choose your time</legend>
        <label>Court</label>
        <select class="form-select" name="court">
            <?php foreach($courts as $c){ ?><option value="<?= $c['courtID'] ?>" <?= $c['courtID']==$courtID ? 'selected' : '' ?>><?= e($c['courtName']) ?></option><?php } ?>
        </select><br>
        <label>Date</label>
        <input class="form-control" type="date" name="date" min="<?= $today ?>" value="<?= e($date) ?>"><br>
        <label>Start time</label>
        <select class="form-select" name="start">
            <?php for($h=6;$h<22;$h++){ ?><option value="<?= $h ?>" <?= $h==$start ? 'selected' : '' ?>><?= fTime(sprintf('%02d:00',$h)) ?></option><?php } ?>
        </select><br>
        <label>How many hours?</label>
        <select class="form-select" name="hours">
            <?php for($i=1;$i<=4;$i++){ ?><option value="<?= $i ?>" <?= $i==$hours ? 'selected' : '' ?>><?= $i ?> hour(s)</option><?php } ?>
        </select>
    </fieldset>
    <button type="submit" name="action" value="check" class="btn btn-outline-light">Check taken times</button>
    <button class="btn btn-success" type="submit" name="action" value="book">Book now</button>
</form>

<h2>Taken times on <?= fDate($date) ?></h2>
<?php if(count($busy)==0){ ?>
    <p class="text-secondary">Nothing is taken. The whole day is free.</p>
<?php } else { ?>
<table class="table align-middle">
    <tr><th>Time</th><th>Reason</th></tr>
    <?php foreach($busy as $b){ ?>
    <tr><td><?= fTime($b['startTime']) ?> to <?= fTime($b['endTime']) ?></td><td><?= e($b['what']) ?></td></tr>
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
