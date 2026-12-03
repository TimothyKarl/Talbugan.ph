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

if(!isset($_SESSION['role'])){ header("Location: login.php"); exit; }
$isAdmin=($_SESSION['role']=='admin');
$id=$_SESSION['id'];

if($_SERVER['REQUEST_METHOD']=='POST'){
    if($_POST['action']=='info'){
        $fname=trim($_POST['firstName']);
        $lname=trim($_POST['lastName']);
        $bday=$_POST['birthday'];
        if($bday==""){ $bday=null; }
        if($fname=="" || $lname==""){
            $_SESSION['msg']="First and last name are required.";
        } else {
            if($isAdmin){
                runQuery($connect,"UPDATE adminAccount SET firstName=?,lastName=?,birthday=? WHERE adminNo=?",[$fname,$lname,$bday,$id]);
            } else {
                $sports="";
                if(isset($_POST['sports'])){ $sports=implode(", ",$_POST['sports']); }
                runQuery($connect,"UPDATE playerAccount SET firstName=?,lastName=?,birthday=?,skillLevel=?,preferredSports=? WHERE playerNo=?",
                         [$fname,$lname,$bday,$_POST['skillLevel'],$sports,$id]);
            }
            $_SESSION['name']=$fname;
            $_SESSION['msg']="Profile updated.";
        }
    }
    if($_POST['action']=='avatar'){
        $ext=strtolower(pathinfo($_FILES['avatar']['name'],PATHINFO_EXTENSION));
        if(in_array($ext,['jpg','jpeg','png','webp'])){
            if(!is_dir("uploads/avatars")){ mkdir("uploads/avatars",0777,true); }
            $filename=time().rand(100,999).".".$ext;
            $path="uploads/avatars/".$filename;
            if(move_uploaded_file($_FILES['avatar']['tmp_name'],$path)){
                if($isAdmin){
                    runQuery($connect,"INSERT INTO adminUpload (filename,filepath,adminNo) VALUES (?,?,?)",[$filename,$path,$id]);
                } else {
                    runQuery($connect,"INSERT INTO playerUpload (filename,filepath,playerNo) VALUES (?,?,?)",[$filename,$path,$id]);
                }
                $_SESSION['msg']="Profile picture updated.";
            } else { $_SESSION['msg']="Could not save the file."; }
        } else { $_SESSION['msg']="Only JPG, PNG or WEBP images are allowed."; }
    }
    header("Location: profile.php");
    exit;
}

if($isAdmin){
    $me=getRow($connect,"SELECT * FROM adminAccount WHERE adminNo=?",[$id]);
    $pic=getRow($connect,"SELECT TOP 1 filepath FROM adminUpload WHERE adminNo=? ORDER BY dateUploaded DESC",[$id]);
} else {
    $me=getRow($connect,"SELECT * FROM playerAccount WHERE playerNo=?",[$id]);
    $pic=getRow($connect,"SELECT TOP 1 filepath FROM playerUpload WHERE playerNo=? ORDER BY dateUploaded DESC",[$id]);
    $mySports=explode(", ",(string)$me['preferredSports']);
}
?>
<!DOCTYPE html>
<html lang="en" data-bs-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Profile | Talbugan.ph</title>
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

<div class="card card-body mb-3 text-center">
    <?php if($pic){ ?><img class="avatar" src="<?= e($pic['filepath']) ?>" alt=""><?php } else { ?><div class="avatar initial"><?= e(strtoupper(substr($me['username'],0,1))) ?></div><?php } ?>
    <h2><?= e($me['firstName']." ".$me['lastName']) ?></h2>
    <p class="text-secondary">@<?= e($me['username']) ?> · <?= e($me['email']) ?> · <?= $isAdmin ? 'Venue admin' : 'Player' ?></p>
    <?php if(!$isAdmin){ ?><p class="text-secondary">Skill: <?= e($me['skillLevel']) ?> · Sports: <?= e($me['preferredSports'] ?: 'Not set') ?></p><?php } ?>
    <form action="profile.php" method="POST" enctype="multipart/form-data">
        <input type="hidden" name="action" value="avatar">
        <input class="form-control" type="file" name="avatar" accept=".jpg,.jpeg,.png,.webp" required>
        <button class="btn btn-success" type="submit">Upload picture</button>
    </form>
</div>

<form action="profile.php" method="POST" class="formbox card card-body mb-3 mx-auto">
    <h2>Edit profile</h2>
    <input type="hidden" name="action" value="info">
    <fieldset><legend>Personal Details</legend>
        <label>First Name</label>
        <input class="form-control" type="text" name="firstName" value="<?= e($me['firstName']) ?>" required><br>
        <label>Last Name</label>
        <input class="form-control" type="text" name="lastName" value="<?= e($me['lastName']) ?>" required><br>
        <label>Birth date</label>
        <input class="form-control" type="date" name="birthday" value="<?= e($me['birthday']) ?>">
    </fieldset>
    <?php if(!$isAdmin){ ?>
    <fieldset><legend>Player Preferences</legend>
        <label>Skill Level</label>
        <select class="form-select" name="skillLevel">
            <?php foreach(['Beginner','Intermediate','Advanced'] as $l){ ?><option <?= $me['skillLevel']==$l ? 'selected' : '' ?>><?= $l ?></option><?php } ?>
        </select><br>
        <label>Preferred Sports</label><br>
        <?php foreach(['Pickleball','Badminton','Basketball','Volleyball','Tennis','Table Tennis'] as $s){ ?>
            <label><input class="form-check-input" type="checkbox" name="sports[]" value="<?= $s ?>" <?= in_array($s,$mySports) ? 'checked' : '' ?>><?= $s ?></label>
        <?php } ?>
    </fieldset>
    <?php } ?>
    <button class="btn btn-success" type="submit">Save changes</button>
</form>
</main>
<footer class="text-center py-4 border-top mt-5 text-secondary">
    <p class="tagline">Talbugan Tayo!</p>
    <p>Talbugan.ph &middot; Court rentals and open play</p>
</footer>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
