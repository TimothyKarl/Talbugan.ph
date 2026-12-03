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

// Featured venues = the 8 venues with the most confirmed bookings
$venues=getRows($connect,"SELECT TOP 8 v.venueID,v.venueName,v.location,v.description,v.numCourts,
    (SELECT TOP 1 filepath FROM venueUpload u WHERE u.venueID=v.venueID ORDER BY u.dateUploaded DESC) AS photo,
    (SELECT MIN(hourlyRate) FROM courtInfo c WHERE c.venueID=v.venueID) AS fromRate,
    (SELECT COUNT(*) FROM bookings b JOIN courtInfo c2 ON c2.courtID=b.courtID WHERE c2.venueID=v.venueID AND b.status='confirmed') AS bookCount,
    (SELECT AVG(CAST(rating AS FLOAT)) FROM venueReview r WHERE r.venueID=v.venueID) AS avgRating,
    (SELECT COUNT(*) FROM venueReview r WHERE r.venueID=v.venueID) AS reviewCount
    FROM venueInfo v ORDER BY bookCount DESC, v.venueID DESC");

$plays=getRows($connect,$playSql." WHERE o.status='open' AND o.playDate>=? ORDER BY o.playDate,o.startTime",[date('Y-m-d')]);
$plays=array_slice($plays,0,4);
$n=count($venues);
?>
<!DOCTYPE html>
<html lang="en" data-bs-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Home | Talbugan.ph</title>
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

<?php if($n>0){ ?>
<style>
<?php for($i=0;$i<$n;$i++){ ?>
#s<?= $i ?>:checked ~ .slide-<?= $i ?> { opacity: 1; visibility: visible; }
#s<?= $i ?>:checked ~ .dots label[for="s<?= $i ?>"] { width: 40px; background: #ff2e3e; }
<?php } ?>
</style>
<?php } ?>
<?php if(count($venues)==0){ ?>
<section class="hero-empty">
    <h1>Talbugan Tayo!</h1>
    <p>No venues have been listed yet. Venue admins can register and add the first one.</p>
    <a class="btn btn-success" href="register.php">Register</a>
</section>
<?php } else { ?>
<!-- Carousel with no JavaScript: every slide has a hidden radio button.
     The arrows and dots are <label>s that tick a radio, and the CSS above shows the slide of the ticked one. -->
<section class="hero">
<?php for($i=0;$i<$n;$i++){ ?>
    <input class="form-check-input" type="radio" class="slide-radio" name="slide" id="s<?= $i ?>" <?= $i==0 ? 'checked' : '' ?>>
<?php } ?>

<?php foreach($venues as $i=>$v){
    $prev=($i-1+$n)%$n;
    $next=($i+1)%$n;
    $desc=(string)$v['description'];
    if(strlen($desc)>160){ $desc=substr($desc,0,157)."..."; }
    $photo="linear-gradient(135deg,#5a1118,#0a0a0b)";
    if($v['photo']){ $photo="url('".e($v['photo'])."')"; } ?>
    <div class="slide slide-<?= $i ?>">
        <div class="slide-bg" style="background-image: <?= $photo ?>"></div>
        <div class="slide-shade"></div>
        <?php if($n>1){ ?>
        <div class="arrows">
            <label for="s<?= $prev ?>" class="arrow">&#8249;</label>
            <label for="s<?= $next ?>" class="arrow">&#8250;</label>
        </div>
        <?php } ?>
        <div class="slide-content">
            <p class="kicker">Talbugan Tayo!</p>
            <p>
                <span class="badge text-bg-dark fs-6 me-1"><?= e($v['location']) ?></span>
                <span class="badge text-bg-dark fs-6 me-1"><?= $v['numCourts'] ?> court(s)</span>
                <?php if($v['fromRate']!==null){ ?><span class="badge text-bg-dark fs-6 me-1">from <?= peso($v['fromRate']) ?>/hr</span><?php } ?>
                <?php if($v['reviewCount']>0){ ?><span class="badge text-bg-dark fs-6 me-1">★ <?= number_format($v['avgRating'],1) ?></span><?php } ?>
                <?php if($v['bookCount']>0){ ?><span class="badge text-bg-dark fs-6 me-1"><?= $v['bookCount'] ?> booking(s)</span><?php } ?>
            </p>
            <h1><?= e($v['venueName']) ?></h1>
            <p class="desc"><?= e($desc) ?></p>
            <a class="btn btn-success" href="venue.php?id=<?= $v['venueID'] ?>">BOOK NOW</a>
            <a class="btn btn-outline-light" href="venue.php?id=<?= $v['venueID'] ?>">DETAILS</a>
        </div>
    </div>
<?php } ?>

<?php if($n>1){ ?>
    <div class="dots">
        <?php for($i=0;$i<$n;$i++){ ?><label for="s<?= $i ?>"></label><?php } ?>
    </div>
<?php } ?>
</section>
<?php } ?>

<h2>Featured Venues</h2>
<p class="text-secondary">Our most-booked venues.</p>
<?php if(count($venues)==0){ ?>
    <p class="text-secondary">No venues have been listed yet.</p>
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
    <p><a href="venues.php">See all venues &rarr;</a></p>
<?php } ?>

<h2>Upcoming Open Play</h2>
<?php if(count($plays)==0){ ?>
    <p class="text-secondary">No open play sessions are scheduled yet.</p>
<?php } else { ?>
    <div class="row row-cols-1 row-cols-sm-2 row-cols-lg-3 g-3 my-2">
    <?php foreach($plays as $p){ ?>
        <a class="card h-100 text-reset text-decoration-none" href="openplay.php?venue=<?= $p['venueID'] ?>"><div class="card-body">
            <h3><?= e($p['title']) ?></h3>
            <p><?= e($p['venueName']) ?> · <?= e($p['courtName']) ?></p>
            <p><?= fDate($p['playDate']) ?>, <?= fTime($p['startTime']) ?> to <?= fTime($p['endTime']) ?></p>
            <p><?= $p['slotsLeft'] ?> of <?= $p['maxSlots'] ?> slots left · <?= peso($p['pricePerSlot']) ?></p>
        </div></a>
    <?php } ?>
    </div>
    <p><a href="openplay.php">See all open play &rarr;</a></p>
<?php } ?>
</main>
<footer class="text-center py-4 border-top mt-5 text-secondary">
    <p class="tagline">Talbugan Tayo!</p>
    <p>Talbugan.ph &middot; Court rentals and open play</p>
</footer>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
