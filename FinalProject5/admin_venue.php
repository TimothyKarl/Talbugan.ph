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

// saves the chosen picture into $folder, returns its path (or "" if none / not allowed)
function savePicture($field,$folder){
    if(!isset($_FILES[$field]) || $_FILES[$field]['error']!=0){ return ""; }
    $ext=strtolower(pathinfo($_FILES[$field]['name'],PATHINFO_EXTENSION));
    if(!in_array($ext,['jpg','jpeg','png','webp'])){ return ""; }
    if(!is_dir($folder)){ mkdir($folder,0777,true); }
    $path=$folder."/".time().rand(100,999).".".$ext;
    if(move_uploaded_file($_FILES[$field]['tmp_name'],$path)){ return $path; }
    return "";
}

$id=(int)($_GET['id'] ?? $_POST['id'] ?? 0);
$v=getRow($connect,"SELECT * FROM venueInfo WHERE venueID=? AND adminNo=?",[$id,$_SESSION['id']]);
if(!$v){ $_SESSION['msg']="Venue not found."; header("Location: admin_venues.php"); exit; }

if($_SERVER['REQUEST_METHOD']=='POST'){
    $action=$_POST['action'];

    if($action=="update_venue"){
        $name=trim($_POST['venueName']);
        $location=trim($_POST['location']);
        if($name=="" || $location==""){ $_SESSION['msg']="Name and location are required."; }
        else{
            runQuery($connect,"UPDATE venueInfo SET venueName=?,location=?,description=? WHERE venueID=?",
                     [$name,$location,substr(trim($_POST['description']),0,300),$id]);
            $_SESSION['msg']="Venue details saved.";
        }
    }

    if($action=="add_court"){
        $name=trim($_POST['courtName']);
        $rate=(float)$_POST['hourlyRate'];
        if($name=="" || $rate<0){ $_SESSION['msg']="Enter a court name and a valid rate."; }
        else{
            runQuery($connect,"INSERT INTO courtInfo (courtName,venueID,hourlyRate) VALUES (?,?,?)",[$name,$id,$rate]);
            runQuery($connect,"UPDATE venueInfo SET numCourts=(SELECT COUNT(*) FROM courtInfo WHERE venueID=?) WHERE venueID=?",[$id,$id]);
            $_SESSION['msg']="Court added.";
        }
    }

    if($action=="save_court"){
        $name=trim($_POST['courtName']);
        $rate=(float)$_POST['hourlyRate'];
        if($name=="" || $rate<0){ $_SESSION['msg']="Enter a court name and a valid rate."; }
        else{
            runQuery($connect,"UPDATE courtInfo SET courtName=?,hourlyRate=? WHERE courtID=? AND venueID=?",[$name,$rate,(int)$_POST['courtID'],$id]);
            $_SESSION['msg']="Court updated. New rates only apply to future bookings.";
        }
    }

    if($action=="delete_court"){
        // a court with bookings or open play on record can't be deleted (that is the players' history)
        $courtID=(int)$_POST['courtID'];
        $used=getRow($connect,"SELECT 1 AS x FROM bookings WHERE courtID=? UNION SELECT 1 FROM openPlay WHERE courtID=?",[$courtID,$courtID]);
        if($used){
            $_SESSION['msg']="This court has bookings or open play on record, so it can't be deleted. Rename it or block its hours instead.";
        } else {
            runQuery($connect,"DELETE FROM courtBlock WHERE courtID=?",[$courtID]);
            runQuery($connect,"DELETE FROM courtInfo WHERE courtID=? AND venueID=?",[$courtID,$id]);
            runQuery($connect,"UPDATE venueInfo SET numCourts=(SELECT COUNT(*) FROM courtInfo WHERE venueID=?) WHERE venueID=?",[$id,$id]);
            $_SESSION['msg']="Court deleted.";
        }
    }

    if($action=="add_photo"){
        $path=savePicture('photo','uploads/venues');
        if($path==""){ $_SESSION['msg']="Choose a JPG, PNG or WEBP image."; }
        else{
            runQuery($connect,"INSERT INTO venueUpload (filename,filepath,venueID) VALUES (?,?,?)",[basename($path),$path,$id]);
            $_SESSION['msg']="Photo uploaded.";
        }
    }

    if($action=="delete_photo"){
        $p=getRow($connect,"SELECT vUpload_ID,filepath FROM venueUpload WHERE vUpload_ID=? AND venueID=?",[(int)$_POST['photoID'],$id]);
        if($p){
            runQuery($connect,"DELETE FROM venueUpload WHERE vUpload_ID=?",[$p['vUpload_ID']]);
            if(is_file($p['filepath'])){ unlink($p['filepath']); }
            $_SESSION['msg']="Photo removed.";
        }
    }
    header("Location: admin_venue.php?id=".$id);
    exit;
}

$courts=getRows($connect,"SELECT courtID,courtName,hourlyRate FROM courtInfo WHERE venueID=? ORDER BY courtID",[$id]);
$photos=getRows($connect,"SELECT vUpload_ID,filepath FROM venueUpload WHERE venueID=? ORDER BY dateUploaded DESC",[$id]);
?>
<!DOCTYPE html>
<html lang="en" data-bs-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Venue | Talbugan.ph</title>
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

<p><a href="admin_venues.php">&larr; My venues</a> · <a href="venue.php?id=<?= $id ?>">View public page</a></p>
<h1><?= e($v['venueName']) ?></h1>

<form action="admin_venue.php" method="POST" class="formbox card card-body mb-3">
    <input type="hidden" name="action" value="update_venue">
    <input type="hidden" name="id" value="<?= $id ?>">
    <fieldset><legend>Venue details</legend>
        <label>Venue name</label>
        <input class="form-control" type="text" name="venueName" value="<?= e($v['venueName']) ?>" required><br>
        <label>Location</label>
        <input class="form-control" type="text" name="location" value="<?= e($v['location']) ?>" required><br>
        <label>Description (max 300)</label><br>
        <textarea class="form-control" name="description" rows="3" cols="40" maxlength="300"><?= e($v['description']) ?></textarea>
    </fieldset>
    <button class="btn btn-success" type="submit">Save details</button>
</form>

<h2>Courts (<?= count($courts) ?>)</h2>
<?php foreach($courts as $c){ ?>
<form action="admin_venue.php" method="POST" class="card card-body mb-3">
    <input type="hidden" name="id" value="<?= $id ?>">
    <input type="hidden" name="courtID" value="<?= $c['courtID'] ?>">
    <input class="form-control" type="text" name="courtName" value="<?= e($c['courtName']) ?>" required>
    <input class="form-control" type="number" name="hourlyRate" min="0" step="0.01" value="<?= e($c['hourlyRate']) ?>" required> ₱ / hour
    <button type="submit" name="action" value="save_court" class="btn btn-success btn-sm">Save</button>
    <button type="submit" name="action" value="delete_court" class="btn btn-danger btn-sm" formnovalidate>Delete</button>
</form>
<?php } ?>

<form action="admin_venue.php" method="POST" class="card card-body mb-3">
    <h3>Add another court</h3>
    <input type="hidden" name="action" value="add_court">
    <input type="hidden" name="id" value="<?= $id ?>">
    <input class="form-control" type="text" name="courtName" placeholder="Court name" required>
    <input class="form-control" type="number" name="hourlyRate" min="0" step="0.01" placeholder="Rate per hour" required>
    <button class="btn btn-success" type="submit">Add court</button>
</form>

<h2>Photos</h2>
<?php if(count($photos)==0){ ?><p class="text-secondary">No photos yet. The newest photo is used as the cover.</p><?php } ?>
<div class="gallery">
<?php foreach($photos as $p){ ?>
    <form action="admin_venue.php" method="POST">
        <img src="<?= e($p['filepath']) ?>" alt=""><br>
        <input type="hidden" name="action" value="delete_photo">
        <input type="hidden" name="id" value="<?= $id ?>">
        <input type="hidden" name="photoID" value="<?= $p['vUpload_ID'] ?>">
        <button type="submit" class="btn btn-danger btn-sm">Remove</button>
    </form>
<?php } ?>
</div>
<form action="admin_venue.php" method="POST" enctype="multipart/form-data" class="card card-body mb-3">
    <input type="hidden" name="action" value="add_photo">
    <input type="hidden" name="id" value="<?= $id ?>">
    <input class="form-control" type="file" name="photo" accept=".jpg,.jpeg,.png,.webp" required>
    <button class="btn btn-success" type="submit">Upload photo</button>
</form>
</main>
<footer class="text-center py-4 border-top mt-5 text-secondary">
    <p class="tagline">Talbugan Tayo!</p>
    <p>Talbugan.ph &middot; Court rentals and open play</p>
</footer>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
