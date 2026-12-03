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

// open play sessions, with how many slots are left
$playSql="SELECT o.openPlayID,o.courtID,o.title,o.playDate,o.startTime,o.endTime,o.maxSlots,o.pricePerSlot,o.skillLevel,o.status,
            c.courtName,v.venueID,v.venueName,v.adminNo,
            o.maxSlots-ISNULL((SELECT SUM(j.slotsReserved) FROM openPlayJoin j WHERE j.openPlayID=o.openPlayID AND j.status='joined'),0) AS slotsLeft
          FROM openPlay o JOIN courtInfo c ON c.courtID=o.courtID JOIN venueInfo v ON v.venueID=c.venueID ";

if(($_SESSION['role'] ?? '')!='admin'){
    $_SESSION['msg']="Please log in as a venue admin to view that page.";
    header("Location: login.php");
    exit;
}

$id=(int)($_GET['id'] ?? $_POST['id'] ?? 0);
$p=getRow($connect,$playSql." WHERE o.openPlayID=? AND v.adminNo=?",[$id,$_SESSION['id']]);
if(!$p){ $_SESSION['msg']="Session not found."; header("Location: admin_openplay.php"); exit; }
$reserved=$p['maxSlots']-$p['slotsLeft'];
$error="";

if($_SERVER['REQUEST_METHOD']=='POST'){
    if($_POST['action']=="delete"){
        if($reserved>0){
            // players already joined: keep their history, just cancel
            runQuery($connect,"UPDATE openPlay SET status='cancelled' WHERE openPlayID=?",[$id]);
            $_SESSION['msg']="Players had already joined, so the session was cancelled instead of deleted.";
        } else {
            runQuery($connect,"DELETE FROM openPlayJoin WHERE openPlayID=?",[$id]);
            runQuery($connect,"DELETE FROM openPlay WHERE openPlayID=?",[$id]);
            $_SESSION['msg']="Session deleted.";
        }
        header("Location: admin_openplay.php");
        exit;
    }
    $title=trim($_POST['title']);
    $maxSlots=(int)$_POST['maxSlots'];
    $price=(float)$_POST['pricePerSlot'];
    $skill=$_POST['skillLevel'];
    if($skill==""){ $skill=null; }
    $status=$_POST['status'];
    if($title==""){ $error="Title is required."; }
    elseif($maxSlots<max(1,$reserved)){ $error="Max slots cannot be lower than the ".$reserved." slot(s) already reserved."; }
    elseif($price<0){ $error="Price cannot be negative."; }
    else{
        runQuery($connect,"UPDATE openPlay SET title=?,maxSlots=?,pricePerSlot=?,skillLevel=?,status=? WHERE openPlayID=?",
                 [$title,$maxSlots,$price,$skill,$status,$id]);
        $_SESSION['msg']="Session updated.";
        header("Location: admin_openplay.php");
        exit;
    }
}
$players=getRows($connect,"SELECT j.slotsReserved,pl.firstName,pl.lastName,pl.username FROM openPlayJoin j
                           JOIN playerAccount pl ON pl.playerNo=j.playerNo WHERE j.openPlayID=? AND j.status='joined'",[$id]);
?>
<!DOCTYPE html>
<html lang="en" data-bs-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit open play | Talbugan.ph</title>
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

<p><a href="admin_openplay.php">&larr; All sessions</a></p>
<h1>Edit session</h1>
<p class="text-secondary"><?= e($p['venueName']." · ".$p['courtName']) ?> · <?= fDate($p['playDate']) ?>, <?= fTime($p['startTime']) ?> to <?= fTime($p['endTime']) ?>
   (to change the court or time, delete this session and create a new one)</p>
<?php if($error!=""){ echo "<div class='alert alert-danger'>".e($error)."</div>"; } ?>

<form action="admin_openplay_edit.php" method="POST" class="formbox card card-body mb-3">
    <input type="hidden" name="id" value="<?= $id ?>">
    <input type="hidden" name="action" value="save">
    <fieldset><legend>Session details</legend>
        <label>Title</label>
        <input class="form-control" type="text" name="title" value="<?= e($p['title']) ?>" required><br>
        <label>Max slots (<?= $reserved ?> reserved)</label>
        <input class="form-control" type="number" name="maxSlots" min="<?= max(1,$reserved) ?>" value="<?= e($p['maxSlots']) ?>" required><br>
        <label>Price per slot (₱)</label>
        <input class="form-control" type="number" name="pricePerSlot" min="0" step="0.01" value="<?= e($p['pricePerSlot']) ?>" required><br>
        <label>Skill level</label>
        <select class="form-select" name="skillLevel">
            <option value="">All levels</option>
            <?php foreach(['Beginner','Intermediate','Advanced'] as $l){ ?><option <?= $p['skillLevel']==$l ? 'selected' : '' ?>><?= $l ?></option><?php } ?>
        </select><br>
        <label>Status</label>
        <select class="form-select" name="status">
            <option value="open" <?= $p['status']=='open' ? 'selected' : '' ?>>Open</option>
            <option value="cancelled" <?= $p['status']=='cancelled' ? 'selected' : '' ?>>Cancelled</option>
        </select>
    </fieldset>
    <button class="btn btn-success" type="submit">Save changes</button>
</form>

<h2>Roster (<?= $reserved ?> of <?= $p['maxSlots'] ?> slots taken)</h2>
<?php if(count($players)==0){ ?><p class="text-secondary">Nobody has joined yet.</p><?php } else { ?>
<table class="table align-middle">
    <tr><th>Player</th><th>Slots</th></tr>
    <?php foreach($players as $r){ ?><tr><td><?= e($r['firstName']." ".$r['lastName']) ?> (<?= e($r['username']) ?>)</td><td><?= $r['slotsReserved'] ?></td></tr><?php } ?>
</table>
<?php } ?>

<form action="admin_openplay_edit.php" method="POST" class="card card-body mb-3">
    <h3>Delete session</h3>
    <p class="text-secondary"><?= $reserved>0 ? 'Players have joined, so this will cancel the session instead of erasing it.' : 'Nobody has joined, so this removes the session completely.' ?></p>
    <input type="hidden" name="id" value="<?= $id ?>">
    <input type="hidden" name="action" value="delete">
    <button type="submit" class="btn btn-danger"><?= $reserved>0 ? 'Cancel session' : 'Delete session' ?></button>
</form>
</main>
<footer class="text-center py-4 border-top mt-5 text-secondary">
    <p class="tagline">Talbugan Tayo!</p>
    <p>Talbugan.ph &middot; Court rentals and open play</p>
</footer>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
