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

if(isset($_SESSION['role'])){ header("Location: index.php"); exit; }
$error="";
if($_SERVER['REQUEST_METHOD']=='POST'){
    $role=$_POST['role'];
    $username=trim($_POST['username']);
    $email=trim($_POST['email']);
    $password=$_POST['password'];
    $cpassword=$_POST['cpassword'];
    $fname=trim($_POST['firstName']);
    $lname=trim($_POST['lastName']);
    $bday=$_POST['birthday'];
    $skill=$_POST['skillLevel'];
    $sports="";
    if(isset($_POST['sports'])){ $sports=implode(", ",$_POST['sports']); }

    if(strlen($username)<3){ $error="Username must be at least 3 characters."; }
    elseif(!filter_var($email,FILTER_VALIDATE_EMAIL)){ $error="Please enter a valid email."; }
    elseif(strlen($password)<6){ $error="Password must be at least 6 characters."; }
    elseif($password!=$cpassword){ $error="Passwords do not match."; }
    elseif($fname=="" || $lname==""){ $error="First and last name are required."; }
    else{
        // same username or email can't be used twice (players and admins)
        $dup=getRow($connect,"SELECT username FROM playerAccount WHERE username=? OR email=?
                              UNION SELECT username FROM adminAccount WHERE username=? OR email=?",
                              [$username,$email,$username,$email]);
        if($dup){
            $error="That username or email is already registered.";
        } else {
            $hash=password_hash($password,PASSWORD_DEFAULT);
            if($bday==""){ $bday=null; }
            if($role=="admin"){
                runQuery($connect,"INSERT INTO adminAccount (username,email,password,firstName,lastName,birthday) VALUES (?,?,?,?,?,?)",
                         [$username,$email,$hash,$fname,$lname,$bday]);
            } else {
                runQuery($connect,"INSERT INTO playerAccount (username,email,password,firstName,lastName,birthday,skillLevel,preferredSports) VALUES (?,?,?,?,?,?,?,?)",
                         [$username,$email,$hash,$fname,$lname,$bday,$skill,$sports]);
            }
            $_SESSION['msg']="Account created! You can log in now.";
            header("Location: login.php");
            exit;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en" data-bs-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Register | Talbugan.ph</title>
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

<form action="register.php" method="POST" class="formbox card card-body mb-3 mx-auto">
        <h1>Create Account</h1>
    <?php if($error!=""){ echo "<div class='alert alert-danger'>".e($error)."</div>"; } ?>

    <fieldset><legend>1.) Account Type</legend>
        <label><input class="form-check-input" type="radio" name="role" value="player" checked>Player</label>
        <label><input class="form-check-input" type="radio" name="role" value="admin">Venue Admin</label>
    </fieldset>

    <fieldset><legend>2.) Account Information</legend>
        <label>Username *</label>
        <input class="form-control" type="text" name="username" value="<?= e($_POST['username'] ?? '') ?>" required><br>
        <label>Email *</label>
        <input class="form-control" type="email" name="email" value="<?= e($_POST['email'] ?? '') ?>" placeholder="you@example.com" required><br>
        <label>Password *</label>
        <input class="form-control" type="password" name="password" required><br>
        <label>Confirm Password *</label>
        <input class="form-control" type="password" name="cpassword" required>
    </fieldset>

    <fieldset><legend>3.) Personal Details</legend>
        <label>First Name *</label>
        <input class="form-control" type="text" name="firstName" value="<?= e($_POST['firstName'] ?? '') ?>" required><br>
        <label>Last Name *</label>
        <input class="form-control" type="text" name="lastName" value="<?= e($_POST['lastName'] ?? '') ?>" required><br>
        <label>Birth date</label>
        <input class="form-control" type="date" name="birthday" value="<?= e($_POST['birthday'] ?? '') ?>">
    </fieldset>

    <fieldset><legend>4.) Player Preferences (players only)</legend>
        <label>Skill Level</label>
        <select class="form-select" name="skillLevel">
            <option>Beginner</option>
            <option>Intermediate</option>
            <option>Advanced</option>
        </select><br>
        <label>Preferred Sports</label><br>
        <label><input class="form-check-input" type="checkbox" name="sports[]" value="Pickleball">Pickleball</label>
        <label><input class="form-check-input" type="checkbox" name="sports[]" value="Badminton">Badminton</label>
        <label><input class="form-check-input" type="checkbox" name="sports[]" value="Basketball">Basketball</label>
        <label><input class="form-check-input" type="checkbox" name="sports[]" value="Volleyball">Volleyball</label>
        <label><input class="form-check-input" type="checkbox" name="sports[]" value="Tennis">Tennis</label>
        <label><input class="form-check-input" type="checkbox" name="sports[]" value="Table Tennis">Table Tennis</label>
    </fieldset>

    <button class="btn btn-success" type="submit">Create Account</button>
    <p>Already registered? <a href="login.php">Login</a></p>
</form>
</main>
<footer class="text-center py-4 border-top mt-5 text-secondary">
    <p class="tagline">Talbugan Tayo!</p>
    <p>Talbugan.ph &middot; Court rentals and open play</p>
</footer>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
