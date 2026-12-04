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

// open play sessions, with how many slots are left
$playSql="SELECT o.openPlayID,o.courtID,o.title,o.playDate,o.startTime,o.endTime,o.maxSlots,o.pricePerSlot,o.skillLevel,o.status,
            c.courtName,v.venueID,v.venueName,v.adminNo,
            o.maxSlots-ISNULL((SELECT SUM(j.slotsReserved) FROM openPlayJoin j WHERE j.openPlayID=o.openPlayID AND j.status='joined'),0) AS slotsLeft
          FROM openPlay o JOIN courtInfo c ON c.courtID=o.courtID JOIN venueInfo v ON v.venueID=c.venueID ";

$a=$_SESSION['id'];
$myCourts=getRows($connect,"SELECT c.courtID,c.courtName,v.venueName FROM courtInfo c JOIN venueInfo v ON v.venueID=c.venueID
                            WHERE v.adminNo=? ORDER BY v.venueName,c.courtID",[$a]);
$error="";
if($_SERVER['REQUEST_METHOD']=='POST'){
    $courtID=(int)$_POST['courtID'];
    $title=trim($_POST['title']);
    $date=$_POST['playDate'];
    $start=$_POST['startTime'];
    $end=$_POST['endTime'];
    $maxSlots=(int)$_POST['maxSlots'];
    $price=(float)$_POST['pricePerSlot'];
    $skill=$_POST['skillLevel'];
    if($skill==""){ $skill=null; }

    $mine=false;
    foreach($myCourts as $c){ if($c['courtID']==$courtID){ $mine=true; } }

    if(!$mine){ $error="Choose one of your courts."; }
    elseif($title==""){ $error="Title is required."; }
    elseif($date<date('Y-m-d') || date('Y-m-d',strtotime($date))!=$date){ $error="Pick a date that is today or later."; }
    elseif($end<=$start){ $error="End time must be after the start time."; }
    elseif($maxSlots<1){ $error="There must be at least 1 slot."; }
    elseif($price<0){ $error="Price cannot be negative."; }
    elseif(!isCourtFree($connect,$courtID,$date,$start,$end)){ $error="That court is already booked, blocked or used for another session at that time."; }
    else{
        runQuery($connect,"INSERT INTO openPlay (courtID,title,playDate,startTime,endTime,maxSlots,pricePerSlot,skillLevel) VALUES (?,?,?,?,?,?,?,?)",
                 [$courtID,$title,$date,$start,$end,$maxSlots,$price,$skill]);
        $_SESSION['msg']="Open play session created.";
        header("Location: admin_openplay.php");
        exit;
    }
}
$list=getRows($connect,$playSql." WHERE v.adminNo=? ORDER BY o.playDate DESC,o.startTime",[$a]);
?>
<!DOCTYPE html>
<html lang="en" data-bs-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Open Play | Talbugan.ph</title>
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

<h1>Open Play Sessions</h1>
<?php if(count($myCourts)==0){ ?>
    <div class="card card-body mb-3"><p>You need at least one court first.</p><a class="btn btn-success" href="admin_venues.php">Add a venue</a></div>
<?php } else { ?>
<form action="admin_openplay.php" method="POST" class="formbox card card-body mb-3">
    <h2>Create a session</h2>
    <?php if($error!=""){ echo "<div class='alert alert-danger'>".e($error)."</div>"; } ?>
    <fieldset><legend>Session details</legend>
        <label>Title *</label>
        <input class="form-control" type="text" name="title" value="<?= e($_POST['title'] ?? '') ?>" placeholder="Friday Night Open Play" required><br>
        <label>Court *</label>
        <select class="form-select" name="courtID">
            <?php foreach($myCourts as $c){ ?><option value="<?= $c['courtID'] ?>"><?= e($c['venueName']." · ".$c['courtName']) ?></option><?php } ?>
        </select><br>
        <label>Date *</label>
        <input class="form-control" type="date" name="playDate" min="<?= date('Y-m-d') ?>" value="<?= e($_POST['playDate'] ?? '') ?>" required><br>
        <label>Start *</label>
        <input class="form-control" type="time" name="startTime" value="<?= e($_POST['startTime'] ?? '18:00') ?>" required>
        <label>End *</label>
        <input class="form-control" type="time" name="endTime" value="<?= e($_POST['endTime'] ?? '20:00') ?>" required><br>
        <label>Max slots *</label>
        <input class="form-control" type="number" name="maxSlots" min="1" value="<?= e($_POST['maxSlots'] ?? '8') ?>" required><br>
        <label>Price per slot (₱) *</label>
        <input class="form-control" type="number" name="pricePerSlot" min="0" step="0.01" value="<?= e($_POST['pricePerSlot'] ?? '150') ?>" required><br>
        <label>Skill level</label>
        <select class="form-select" name="skillLevel">
            <option value="">All levels</option>
            <option>Beginner</option>
            <option>Intermediate</option>
            <option>Advanced</option>
        </select>
    </fieldset>
    <button class="btn btn-success" type="submit">Create session</button>
</form>
<?php } ?>

<h2>Your sessions</h2>
<?php if(count($list)==0){ ?><p class="text-secondary">No sessions yet.</p><?php } else { ?>
<table class="table align-middle">
    <tr><th>Date</th><th>Time</th><th>Session</th><th>Venue · Court</th><th>Slots taken</th><th>Price</th><th>Status</th><th></th></tr>
    <?php foreach($list as $p){ ?>
    <tr>
        <td><?= fDate($p['playDate']) ?></td>
        <td><?= fTime($p['startTime']) ?> to <?= fTime($p['endTime']) ?></td>
        <td><?= e($p['title']) ?></td>
        <td><?= e($p['venueName']." · ".$p['courtName']) ?></td>
        <td><?= $p['maxSlots']-$p['slotsLeft'] ?> / <?= $p['maxSlots'] ?></td>
        <td><?= peso($p['pricePerSlot']) ?></td>
        <td><span class="badge <?= $p['status']=='open' ? 'text-bg-success' : 'text-bg-danger' ?>"><?= e(ucfirst($p['status'])) ?></span></td>
        <td><a class="btn btn-outline-light btn-sm" href="admin_openplay_edit.php?id=<?= $p['openPlayID'] ?>">Edit</a></td>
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
