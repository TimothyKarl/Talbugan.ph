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

if(($_SESSION['role'] ?? '')!='admin'){
    $_SESSION['msg']="Please log in as a venue admin to view that page.";
    header("Location: login.php");
    exit;
}

$a=$_SESSION['id'];
$myCourts=getRows($connect,"SELECT c.courtID,c.courtName,v.venueName FROM courtInfo c JOIN venueInfo v ON v.venueID=c.venueID
                            WHERE v.adminNo=? ORDER BY v.venueName,c.courtID",[$a]);
$error="";
if($_SERVER['REQUEST_METHOD']=='POST'){
    if($_POST['action']=="delete"){
        runQuery($connect,"DELETE b FROM courtBlock b JOIN courtInfo c ON c.courtID=b.courtID JOIN venueInfo v ON v.venueID=c.venueID
                           WHERE b.blockID=? AND v.adminNo=?",[(int)$_POST['blockID'],$a]);
        $_SESSION['msg']="Block removed. Those hours can be booked again.";
        header("Location: admin_blocks.php");
        exit;
    }
    $courtID=(int)$_POST['courtID'];
    $date=$_POST['blockDate'];
    $start=$_POST['startTime'];
    $end=$_POST['endTime'];
    $reason=trim($_POST['reason']);

    $mine=false;
    foreach($myCourts as $c){ if($c['courtID']==$courtID){ $mine=true; } }

    if(!$mine){ $error="Choose one of your courts."; }
    elseif($date<date('Y-m-d') || date('Y-m-d',strtotime($date))!=$date){ $error="Pick a date that is today or later."; }
    elseif($end<=$start){ $error="End time must be after the start time."; }
    elseif(!isCourtFree($connect,$courtID,$date,$start,$end)){ $error="Something is already scheduled on that court at that time. Cancel it first, or pick different hours."; }
    else{
        runQuery($connect,"INSERT INTO courtBlock (courtID,blockDate,startTime,endTime,reason) VALUES (?,?,?,?,?)",
                 [$courtID,$date,$start,$end,substr($reason,0,100)]);
        $_SESSION['msg']="Hours blocked. Players can no longer book them.";
        header("Location: admin_blocks.php");
        exit;
    }
}
$blocks=getRows($connect,"SELECT b.blockID,b.blockDate,b.startTime,b.endTime,b.reason,c.courtName,v.venueName
                          FROM courtBlock b JOIN courtInfo c ON c.courtID=b.courtID JOIN venueInfo v ON v.venueID=c.venueID
                          WHERE v.adminNo=? AND b.blockDate>=? ORDER BY b.blockDate,b.startTime",[$a,date('Y-m-d')]);
?>
<!DOCTYPE html>
<html lang="en" data-bs-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Blocked Times | Talbugan.ph</title>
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

<h1>Blocked Times</h1>
<p class="text-secondary">Block hours for maintenance or holidays so players can't book them.</p>
<?php if(count($myCourts)==0){ ?>
    <div class="card card-body mb-3"><p>You need a court first.</p><a class="btn btn-success" href="admin_venues.php">Add a venue</a></div>
<?php } else { ?>
<form action="admin_blocks.php" method="POST" class="formbox card card-body mb-3">
    <?php if($error!=""){ echo "<div class='alert alert-danger'>".e($error)."</div>"; } ?>
    <fieldset><legend>Block hours</legend>
        <label>Court *</label>
        <select class="form-select" name="courtID">
            <?php foreach($myCourts as $c){ ?><option value="<?= $c['courtID'] ?>"><?= e($c['venueName']." · ".$c['courtName']) ?></option><?php } ?>
        </select><br>
        <label>Date *</label>
        <input class="form-control" type="date" name="blockDate" min="<?= date('Y-m-d') ?>" value="<?= e($_POST['blockDate'] ?? '') ?>" required><br>
        <label>From *</label>
        <input class="form-control" type="time" name="startTime" value="<?= e($_POST['startTime'] ?? '06:00') ?>" required>
        <label>To *</label>
        <input class="form-control" type="time" name="endTime" value="<?= e($_POST['endTime'] ?? '22:00') ?>" required><br>
        <label>Reason</label>
        <input class="form-control" type="text" name="reason" maxlength="100" value="<?= e($_POST['reason'] ?? '') ?>" placeholder="Floor repair, holiday...">
    </fieldset>
    <button class="btn btn-success" type="submit">Block these hours</button>
</form>
<?php } ?>

<h2>Upcoming blocks</h2>
<?php if(count($blocks)==0){ ?><p class="text-secondary">Nothing is blocked right now.</p><?php } else { ?>
<table class="table align-middle">
    <tr><th>Date</th><th>Time</th><th>Venue · Court</th><th>Reason</th><th></th></tr>
    <?php foreach($blocks as $b){ ?>
    <tr>
        <td><?= fDate($b['blockDate']) ?></td>
        <td><?= fTime($b['startTime']) ?> to <?= fTime($b['endTime']) ?></td>
        <td><?= e($b['venueName']." · ".$b['courtName']) ?></td>
        <td><?= e($b['reason']) ?></td>
        <td>
            <form action="admin_blocks.php" method="POST">
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="blockID" value="<?= $b['blockID'] ?>">
                <button type="submit" class="btn btn-danger btn-sm">Remove</button>
            </form>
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
