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

$today=date('Y-m-d');
$isPlayer=(($_SESSION['role'] ?? '')=='player');

// join or leave (buttons from this page and from the dashboard)
if($_SERVER['REQUEST_METHOD']=='POST' && $isPlayer){
    $id=(int)$_POST['id'];
    $action=$_POST['action'];
    $back="openplay.php";
    if(($_POST['back'] ?? '')=="dashboard"){ $back="dashboard.php"; }

    $o=getRow($connect,$playSql." WHERE o.openPlayID=?",[$id]);
    if(!$o || $o['status']!='open'){
        $_SESSION['msg']="That open play session is not available.";
    } elseif($o['playDate']<$today || ($o['playDate']==$today && substr($o['endTime'],0,5)<=date('H:i'))){
        $_SESSION['msg']="That session has already ended.";
    } else {
        $mine=getRow($connect,"SELECT * FROM openPlayJoin WHERE openPlayID=? AND playerNo=?",[$id,$_SESSION['id']]);
        if($action=="join"){
            $slots=max(1,(int)$_POST['slots']);
            if($mine && $mine['status']=='joined'){
                $_SESSION['msg']="You already joined this session.";
            } elseif($slots>$o['slotsLeft']){
                $_SESSION['msg']="Not enough slots left.";
            } else {
                $total=$slots*$o['pricePerSlot'];
                if($mine){
                    runQuery($connect,"UPDATE openPlayJoin SET status='joined',slotsReserved=?,totalPrice=?,joinedDate=GETDATE() WHERE joinID=?",[$slots,$total,$mine['joinID']]);
                } else {
                    runQuery($connect,"INSERT INTO openPlayJoin (openPlayID,playerNo,slotsReserved,totalPrice) VALUES (?,?,?,?)",[$id,$_SESSION['id'],$slots,$total]);
                }
                $_SESSION['msg']="You joined \"".$o['title']."\" with ".$slots." slot(s).";
            }
        } elseif($action=="leave" && $mine && $mine['status']=='joined'){
            runQuery($connect,"UPDATE openPlayJoin SET status='left' WHERE joinID=?",[$mine['joinID']]);
            $_SESSION['msg']="You left \"".$o['title']."\".";
        }
    }
    header("Location: ".$back);
    exit;
}

$venueFilter=(int)($_GET['venue'] ?? 0);
$venues=getRows($connect,"SELECT venueID,venueName FROM venueInfo ORDER BY venueName");
$sql=$playSql." WHERE o.status='open' AND o.playDate>=?";
$params=[$today];
if($venueFilter>0){ $sql=$sql." AND v.venueID=?"; $params[]=$venueFilter; }
$plays=getRows($connect,$sql." ORDER BY o.playDate,o.startTime",$params);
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

<h1>Open Play</h1>
<form action="openplay.php" method="GET">
    <label>Venue</label>
    <select class="form-select" name="venue">
        <option value="0">All venues</option>
        <?php foreach($venues as $v){ ?><option value="<?= $v['venueID'] ?>" <?= $venueFilter==$v['venueID'] ? 'selected' : '' ?>><?= e($v['venueName']) ?></option><?php } ?>
    </select>
    <button class="btn btn-success" type="submit">Filter</button>
</form>

<?php if(count($plays)==0){ ?><p class="text-secondary">No upcoming open play sessions.</p><?php } ?>
<div class="row row-cols-1 row-cols-sm-2 row-cols-lg-3 g-3 my-2">
<?php foreach($plays as $p){
    $players=getRows($connect,"SELECT j.playerNo,j.slotsReserved,pl.firstName,pl.lastName FROM openPlayJoin j
                                JOIN playerAccount pl ON pl.playerNo=j.playerNo
                                WHERE j.openPlayID=? AND j.status='joined' ORDER BY j.joinedDate",[$p['openPlayID']]);
    $mine=null;
    $names=[];
    foreach($players as $pl){
        $names[]=$pl['firstName']." ".substr($pl['lastName'],0,1).".".($pl['slotsReserved']>1 ? " (x".$pl['slotsReserved'].")" : "");
        if($isPlayer && $pl['playerNo']==$_SESSION['id']){ $mine=$pl; }
    } ?>
    <div class="card h-100 text-reset text-decoration-none"><div class="card-body">
        <h3><?= e($p['title']) ?></h3>
        <p><a href="venue.php?id=<?= $p['venueID'] ?>"><?= e($p['venueName']) ?></a> · <?= e($p['courtName']) ?></p>
        <p><?= fDate($p['playDate']) ?></p>
        <p><?= fTime($p['startTime']) ?> to <?= fTime($p['endTime']) ?> · <?= peso($p['pricePerSlot']) ?> per slot</p>
        <?php if($p['skillLevel']){ ?><p>Skill: <?= e($p['skillLevel']) ?></p><?php } ?>
        <p><strong><?= $p['slotsLeft'] ?></strong> of <?= $p['maxSlots'] ?> slots left</p>
        <p class="text-secondary">Players: <?= count($names)>0 ? e(implode(", ",$names)) : "none yet" ?></p>

        <?php if(!isset($_SESSION['role'])){ ?>
            <a class="btn btn-outline-light" href="login.php">Login to join</a>
        <?php } elseif($isPlayer){ ?>
            <?php if($mine){ ?>
                <form action="openplay.php" method="POST">
                    <span class="badge text-bg-success">You're in (<?= $mine['slotsReserved'] ?> slot/s)</span>
                    <input type="hidden" name="action" value="leave">
                    <input type="hidden" name="id" value="<?= $p['openPlayID'] ?>">
                    <button type="submit" class="btn btn-danger">Leave</button>
                </form>
            <?php } elseif($p['slotsLeft']>0){ ?>
                <form action="openplay.php" method="POST">
                    <input type="hidden" name="action" value="join">
                    <input type="hidden" name="id" value="<?= $p['openPlayID'] ?>">
                    <select class="form-select" name="slots">
                        <?php for($i=1;$i<=min($p['slotsLeft'],8);$i++){ ?><option value="<?= $i ?>"><?= $i ?> slot(s)</option><?php } ?>
                    </select>
                    <button class="btn btn-success" type="submit">Join</button>
                </form>
            <?php } else { ?>
                <span class="badge text-bg-danger">Full</span>
            <?php } ?>
        <?php } ?>
    </div></div>
<?php } ?>
</div>
</main>
<footer class="text-center py-4 border-top mt-5 text-secondary">
    <p class="tagline">Talbugan Tayo!</p>
    <p>Talbugan.ph &middot; Court rentals and open play</p>
</footer>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
