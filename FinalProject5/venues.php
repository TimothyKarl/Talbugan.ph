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

$q=trim($_GET['q'] ?? '');
$sql="SELECT  v.venueID,v.venueName,v.location,v.description,v.numCourts,
    (SELECT TOP 1 filepath FROM venueUpload u WHERE u.venueID=v.venueID ORDER BY u.dateUploaded DESC) AS photo,
    (SELECT MIN(hourlyRate) FROM courtInfo c WHERE c.venueID=v.venueID) AS fromRate,
    (SELECT COUNT(*) FROM bookings b JOIN courtInfo c2 ON c2.courtID=b.courtID WHERE c2.venueID=v.venueID AND b.status='confirmed') AS bookCount,
    (SELECT AVG(CAST(rating AS FLOAT)) FROM venueReview r WHERE r.venueID=v.venueID) AS avgRating,
    (SELECT COUNT(*) FROM venueReview r WHERE r.venueID=v.venueID) AS reviewCount
    FROM venueInfo v";
$params=[];
if($q!=""){
    $sql=$sql." WHERE v.venueName LIKE ? OR v.location LIKE ?
                OR EXISTS (SELECT 1 FROM courtInfo c WHERE c.venueID=v.venueID AND c.courtName LIKE ?)";
    $like="%".$q."%";
    $params=[$like,$like,$like];
}
$venues=getRows($connect,$sql." ORDER BY v.venueName",$params);
?>
<!DOCTYPE html>
<html lang="en" data-bs-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Venues | Talbugan.ph</title>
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

<h1>Venues</h1>
<form action="venues.php" method="GET" class="card card-body mb-3" mx-auto>
    <input class="form-control" type="text" name="q" value="<?= e($q) ?>" placeholder="Search by venue, location or court name">
    <button class="btn btn-success" type="submit">Search</button>
    <?php if($q!=""){ ?><a href="venues.php">Clear</a><?php } ?>
</form>
<?php if(count($venues)==0){ ?>
    <p class="text-secondary">No venues found.</p>
<?php } else { ?>
    <div class="row row-cols-1 row-cols-sm-2 row-cols-lg-3 g-3 my-2">
<?php foreach($venues as $v){ ?>
    <a class="card h-100 text-reset text-decoration-none" href="venue.php?id=<?= $v['venueID'] ?>">
        <div class="thumb" <?php if($v['photo']){ echo "style=\"background-image:url('".e($v['photo'])."')\""; } ?>></div>
        <div class="card-body">
            <h3><?= e($v['venueName']) ?>
                <?php if($v['reviewCount']>0){ ?><span class="text-warning fw-bold">★ <?= number_format($v['avgRating'],1) ?> (<?= $v['reviewCount'] ?>)</span><?php } ?></h3>
            <p><?= e($v['location']) ?></p>
            <p><?= $v['numCourts'] ?> court(s)<?php if($v['fromRate']!==null){ echo " · from ".peso($v['fromRate'])."/hr"; } ?></p>
        </div>
    </a>
<?php } ?>
</div>
<?php } ?>
</main>
<footer class="text-center py-4 border-top mt-5 text-secondary">
    <p class="tagline">Talbugan Tayo!</p>
    <p>Talbugan.ph &middot; Court rentals and open play</p>
</footer>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
