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

$a=$_SESSION['id'];
$error="";
if($_SERVER['REQUEST_METHOD']=='POST'){
    $name=trim($_POST['venueName']);
    $location=trim($_POST['location']);
    $desc=trim($_POST['description']);
    $num=(int)$_POST['numCourts'];
    $rate=(float)$_POST['rate'];
    if($name=="" || $location==""){ $error="Venue name and location are required."; }
    elseif($num<1 || $num>20){ $error="Number of courts must be between 1 and 20."; }
    elseif($rate<0){ $error="Hourly rate cannot be negative."; }
    else{
        runQuery($connect,"INSERT INTO venueInfo (adminNo,venueName,numCourts,location,description) VALUES (?,?,?,?,?)",
                 [$a,$name,$num,$location,substr($desc,0,300)]);
        $row=getRow($connect,"SELECT MAX(venueID) AS id FROM venueInfo WHERE adminNo=?",[$a]);
        $venueID=$row['id'];
        for($i=1;$i<=$num;$i++){
            runQuery($connect,"INSERT INTO courtInfo (courtName,venueID,hourlyRate) VALUES (?,?,?)",["Court ".$i,$venueID,$rate]);
        }
        $path=savePicture('photo','uploads/venues');
        if($path!=""){
            runQuery($connect,"INSERT INTO venueUpload (filename,filepath,venueID) VALUES (?,?,?)",[basename($path),$path,$venueID]);
        }
        $_SESSION['msg']="Venue added. You can rename the courts and add photos here.";
        header("Location: admin_venue.php?id=".$venueID);
        exit;
    }
}
$venues=getRows($connect,"SELECT v.venueID,v.venueName,v.location,v.numCourts,
    (SELECT TOP 1 filepath FROM venueUpload u WHERE u.venueID=v.venueID ORDER BY u.dateUploaded DESC) AS photo,
    (SELECT MIN(hourlyRate) FROM courtInfo c WHERE c.venueID=v.venueID) AS fromRate
    FROM venueInfo v WHERE v.adminNo=? ORDER BY v.venueID DESC",[$a]);
?>
<!DOCTYPE html>
<html lang="en" data-bs-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Venues | Talbugan.ph</title>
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

<h1>My Venues</h1>
<?php if(count($venues)==0){ ?><p class="text-secondary">You haven't added a venue yet.</p><?php } else { ?>
<div class="row row-cols-1 row-cols-sm-2 row-cols-lg-3 g-3 my-2">
<?php foreach($venues as $v){ ?>
    <a class="card h-100 text-reset text-decoration-none" href="admin_venue.php?id=<?= $v['venueID'] ?>">
        <div class="thumb" <?php if($v['photo']){ echo "style=\"background-image:url('".e($v['photo'])."')\""; } ?>></div>
        <div class="card-body">
            <h3><?= e($v['venueName']) ?></h3>
            <p><?= e($v['location']) ?></p>
            <p><?= $v['numCourts'] ?> court(s)<?php if($v['fromRate']!==null){ echo " · from ".peso($v['fromRate'])."/hr"; } ?></p>
            <p class="text-secondary">Click to manage</p>
        </div>
    </a>
<?php } ?>
</div>
<?php } ?>

<form action="admin_venues.php" method="POST" enctype="multipart/form-data" class="formbox card card-body mb-3">
    <h2>Add a venue</h2>
    <?php if($error!=""){ echo "<div class='alert alert-danger'>".e($error)."</div>"; } ?>
    <fieldset><legend>Venue details</legend>
        <label>Venue name *</label>
        <input class="form-control" type="text" name="venueName" value="<?= e($_POST['venueName'] ?? '') ?>" required><br>
        <label>Location *</label>
        <input class="form-control" type="text" name="location" value="<?= e($_POST['location'] ?? '') ?>" placeholder="e.g. Dasmariñas, Cavite" required><br>
        <label>Number of courts *</label>
        <input class="form-control" type="number" name="numCourts" min="1" max="20" value="<?= e($_POST['numCourts'] ?? '1') ?>" required><br>
        <label>Hourly rate per court (₱) *</label>
        <input class="form-control" type="number" name="rate" min="0" step="0.01" value="<?= e($_POST['rate'] ?? '300') ?>" required><br>
        <label>Description (max 300)</label><br>
        <textarea class="form-control" name="description" rows="3" cols="40" maxlength="300"><?= e($_POST['description'] ?? '') ?></textarea><br>
        <label>Cover photo (optional)</label>
        <input class="form-control" type="file" name="photo" accept=".jpg,.jpeg,.png,.webp">
    </fieldset>
    <button class="btn btn-success" type="submit">Add venue</button>
</form>
</main>
<footer class="text-center py-4 border-top mt-5 text-secondary">
    <p class="tagline">Talbugan Tayo!</p>
    <p>Talbugan.ph &middot; Court rentals and open play</p>
</footer>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
