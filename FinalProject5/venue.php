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

// open play sessions, with how many slots are left
$playSql="SELECT o.openPlayID,o.courtID,o.title,o.playDate,o.startTime,o.endTime,o.maxSlots,o.pricePerSlot,o.skillLevel,o.status,
            c.courtName,v.venueID,v.venueName,v.adminNo,
            o.maxSlots-ISNULL((SELECT SUM(j.slotsReserved) FROM openPlayJoin j WHERE j.openPlayID=o.openPlayID AND j.status='joined'),0) AS slotsLeft
          FROM openPlay o JOIN courtInfo c ON c.courtID=o.courtID JOIN venueInfo v ON v.venueID=c.venueID ";

$id=(int)($_GET['id'] ?? $_POST['id'] ?? 0);
$v=getRow($connect,"SELECT v.*,a.firstName AS adminFirst,a.lastName AS adminLast
                    FROM venueInfo v JOIN adminAccount a ON a.adminNo=v.adminNo WHERE v.venueID=?",[$id]);
if(!$v){ $_SESSION['msg']="Venue not found."; header("Location: venues.php"); exit; }
$today=date('Y-m-d');
$isPlayer=(($_SESSION['role'] ?? '')=='player');

// a player may review only after booking or joining open play here
$canReview=false;
if($isPlayer){
    $played=getRow($connect,"SELECT 1 AS x FROM bookings b JOIN courtInfo c ON c.courtID=b.courtID
                             WHERE c.venueID=? AND b.playerNo=? AND b.status='confirmed' AND b.bookingDate<=?
                             UNION
                             SELECT 1 FROM openPlayJoin j JOIN openPlay o ON o.openPlayID=j.openPlayID JOIN courtInfo c ON c.courtID=o.courtID
                             WHERE c.venueID=? AND j.playerNo=? AND j.status='joined' AND o.status='open' AND o.playDate<=?",
                             [$id,$_SESSION['id'],$today,$id,$_SESSION['id'],$today]);
    if($played){ $canReview=true; }
}

if($_SERVER['REQUEST_METHOD']=='POST' && $canReview){
    $rating=(int)$_POST['rating'];
    $comment=trim($_POST['comment']);
    if($rating<1 || $rating>5){
        $_SESSION['msg']="Please pick a rating from 1 to 5.";
    } else {
        $old=getRow($connect,"SELECT reviewID FROM venueReview WHERE venueID=? AND playerNo=?",[$id,$_SESSION['id']]);
        if($old){
            runQuery($connect,"UPDATE venueReview SET rating=?,comment=?,createdDate=GETDATE() WHERE reviewID=?",[$rating,substr($comment,0,300),$old['reviewID']]);
            $_SESSION['msg']="Your review was updated.";
        } else {
            runQuery($connect,"INSERT INTO venueReview (venueID,playerNo,rating,comment) VALUES (?,?,?,?)",[$id,$_SESSION['id'],$rating,substr($comment,0,300)]);
            $_SESSION['msg']="Thanks for your review!";
        }
    }
    header("Location: venue.php?id=".$id);
    exit;
}

$photos=getRows($connect,"SELECT filepath FROM venueUpload WHERE venueID=? ORDER BY dateUploaded DESC",[$id]);
$courts=getRows($connect,"SELECT courtID,courtName,hourlyRate FROM courtInfo WHERE venueID=? ORDER BY courtID",[$id]);
$plays=getRows($connect,$playSql." WHERE o.status='open' AND o.playDate>=? AND v.venueID=? ORDER BY o.playDate,o.startTime",[$today,$id]);
$rs=getRow($connect,"SELECT COUNT(*) AS n,AVG(CAST(rating AS FLOAT)) AS avg FROM venueReview WHERE venueID=?",[$id]);
$reviews=getRows($connect,"SELECT TOP 10 r.rating,r.comment,r.createdDate,p.firstName,p.lastName
                           FROM venueReview r JOIN playerAccount p ON p.playerNo=r.playerNo
                           WHERE r.venueID=? ORDER BY r.createdDate DESC",[$id]);
$myReview=null;
if($isPlayer){ $myReview=getRow($connect,"SELECT rating,comment FROM venueReview WHERE venueID=? AND playerNo=?",[$id,$_SESSION['id']]); }

// "find an available court": check every court of this venue for the chosen date and time
$checked=false;
$avail=[];
if(isset($_GET['date'])){
    $qdate=$_GET['date'];
    $qstart=(int)$_GET['start'];
    $qhours=(int)$_GET['hours'];
    if(date('Y-m-d',strtotime($qdate))==$qdate && $qdate>=$today && $qstart>=6 && $qhours>=1 && $qhours<=4 && $qstart+$qhours<=22){
        $checked=true;
        $s=sprintf('%02d:00',$qstart);
        $en=sprintf('%02d:00',$qstart+$qhours);
        foreach($courts as $c){
            $free=isCourtFree($connect,$c['courtID'],$qdate,$s,$en);
            if($qdate==$today && $qstart<=(int)date('G')){ $free=false; }
            $avail[$c['courtID']]=$free;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en" data-bs-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Venue | Talbugan.ph</title>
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

<h1><?= e($v['venueName']) ?></h1>
<p class="text-secondary"><?= e($v['location']) ?> · managed by <?= e($v['adminFirst']." ".$v['adminLast']) ?></p>
<p>
<?php if($rs['n']>0){ ?><span class="text-warning fw-bold">★ <?= number_format($rs['avg'],1) ?></span> <span class="text-secondary">(<?= $rs['n'] ?> reviews)</span>
<?php } else { ?><span class="text-secondary">No reviews yet</span><?php } ?>
</p>

<?php if(count($photos)>0){ ?>
<div class="gallery"><?php foreach($photos as $p){ ?><img src="<?= e($p['filepath']) ?>" alt=""><?php } ?></div>
<?php } ?>
<?php if($v['description']){ ?><p><?= nl2br(e($v['description'])) ?></p><?php } ?>

<h2>Courts</h2>
<?php if(count($courts)==0){ ?>
    <p class="text-secondary">This venue has not added any courts yet.</p>
<?php } else { ?>
<form action="venue.php" method="GET" class="card card-body mb-3" mx-auto>
    <h3>Find an available court</h3>
    <input type="hidden" name="id" value="<?= $id ?>">
    <label>Date</label>
    <input class="form-control" type="date" name="date" min="<?= $today ?>" value="<?= $checked ? e($qdate) : $today ?>" required>
    <label>Start time</label>
    <select class="form-select" name="start">
        <?php for($h=6;$h<22;$h++){ ?><option value="<?= $h ?>" <?= ($checked && $qstart==$h) || (!$checked && $h==18) ? 'selected' : '' ?>><?= fTime(sprintf('%02d:00',$h)) ?></option><?php } ?>
    </select>
    <label>Hours</label>
    <select class="form-select" name="hours">
        <?php for($i=1;$i<=4;$i++){ ?><option value="<?= $i ?>" <?= ($checked && $qhours==$i) ? 'selected' : '' ?>><?= $i ?> hour(s)</option><?php } ?>
    </select>
    <button class="btn btn-success" type="submit">Check courts</button>
</form>

<div class="row row-cols-1 row-cols-sm-2 row-cols-lg-3 g-3 my-2">
<?php foreach($courts as $c){ ?>
    <div class="card h-100 text-reset text-decoration-none"><div class="card-body">
        <h3><?= e($c['courtName']) ?></h3>
        <p><?= peso($c['hourlyRate']) ?> per hour</p>
        <?php if($checked){ ?>
            <p><span class="badge <?= $avail[$c['courtID']] ? 'text-bg-success' : 'text-bg-danger' ?>"><?= $avail[$c['courtID']] ? 'Available' : 'Not available' ?></span></p>
            <?php if($avail[$c['courtID']]){ ?>
                <a class="btn btn-success" href="book.php?court=<?= $c['courtID'] ?>&date=<?= e($qdate) ?>&start=<?= $qstart ?>&hours=<?= $qhours ?>">Book this slot</a>
            <?php } else { ?>
                <a class="btn btn-outline-light" href="book.php?court=<?= $c['courtID'] ?>&date=<?= e($qdate) ?>">See other times</a>
            <?php } ?>
        <?php } else { ?>
            <a class="btn btn-success" href="book.php?court=<?= $c['courtID'] ?>">Book this court</a>
        <?php } ?>
    </div></div>
<?php } ?>
</div>
<?php } ?>

<h2>Upcoming Open Play</h2>
<?php if(count($plays)==0){ ?>
    <p class="text-secondary">No open play scheduled here right now.</p>
<?php } else { ?>
<div class="row row-cols-1 row-cols-sm-2 row-cols-lg-3 g-3 my-2">
<?php foreach($plays as $p){ ?>
    <a class="card h-100 text-reset text-decoration-none" href="openplay.php?venue=<?= $id ?>"><div class="card-body">
        <h3><?= e($p['title']) ?></h3>
        <p><?= e($p['courtName']) ?></p>
        <p><?= fDate($p['playDate']) ?>, <?= fTime($p['startTime']) ?> to <?= fTime($p['endTime']) ?></p>
        <p><?= $p['slotsLeft'] ?> of <?= $p['maxSlots'] ?> slots left · <?= peso($p['pricePerSlot']) ?></p>
    </div></a>
<?php } ?>
</div>
<?php } ?>

<h2>Reviews</h2>
<?php if($canReview){ ?>
<form action="venue.php" method="POST" class="card card-body mb-3">
    <h3><?= $myReview ? 'Update your review' : 'Leave a review' ?></h3>
    <input type="hidden" name="id" value="<?= $id ?>">
    <select class="form-select" name="rating" required>
        <option value="">Rating</option>
        <?php for($r=5;$r>=1;$r--){ ?><option value="<?= $r ?>" <?= ($myReview && $myReview['rating']==$r) ? 'selected' : '' ?>><?= str_repeat('★',$r) ?> (<?= $r ?>)</option><?php } ?>
    </select>
    <input class="form-control" type="text" name="comment" maxlength="300" placeholder="How was it? (optional)" value="<?= e($myReview['comment'] ?? '') ?>">
    <button class="btn btn-success" type="submit">Save review</button>
</form>
<?php } elseif($isPlayer){ ?>
    <p class="text-secondary">Book a court or join an open play here to leave a review.</p>
<?php } ?>
<?php if(count($reviews)==0){ ?>
    <p class="text-secondary">No reviews yet.</p>
<?php } else { foreach($reviews as $r){ ?>
    <div class="card card-body mb-3">
        <span class="text-warning fw-bold"><?= str_repeat('★',$r['rating']) ?></span>
        <strong><?= e($r['firstName']." ".substr($r['lastName'],0,1).".") ?></strong>
        <span class="text-secondary"><?= date('M j, Y',strtotime($r['createdDate'])) ?></span>
        <?php if($r['comment']){ ?><p><?= e($r['comment']) ?></p><?php } ?>
    </div>
<?php } } ?>
</main>
<footer class="text-center py-4 border-top mt-5 text-secondary">
    <p class="tagline">Talbugan Tayo!</p>
    <p>Talbugan.ph &middot; Court rentals and open play</p>
</footer>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
