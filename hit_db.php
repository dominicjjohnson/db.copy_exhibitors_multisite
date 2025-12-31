<?php
 // V1. Copy exhibitor categories and relationship from one blog ID to another

// --- CONFIG ---
define('DB_DEV',  'nhyhnjypce');
define('DB_LIVE', 'qrxjedwcvv');
define('BLOG_FROM', '33');
define('BLOG_TO', '119');

$dev = true;

if ($dev) {
	$current_db = DB_DEV; //DB_DEV;   // or DB_LIVE
	/* DB_DEV */
	$dbUser = 'nhyhnjypce';
	$dbPass = 'ZsdF2mQDUv';
}
else {
	$current_db = DB_LIVE; //DB_DEV;   // or DB_LIVE
	/* DB_LIVE */
	$dbUser = 'qrxjedwcvv';
	$dbPass = 'ZsdF2mQDUv';
}
$dbHost = 'localhost';

// Connect
$mysqli = new mysqli($dbHost, $dbUser, $dbPass, $current_db);
if ($mysqli->connect_error) {
	die("Connection failed: " . $mysqli->connect_error);
}

// Some query
$result = $mysqli->query("SELECT ID FROM wp_119_posts WHERE post_type='exhibitors'");
$exhibitors = $result->fetch_all(MYSQLI_ASSOC);
$counter = 0;
$dev = false;
foreach ($exhibitors as $row) {
	echo "Processing ExbtrID: ".$row['ID']."\n";
	$counter++;

	if ($dev) {
		if ($counter >= 10) {
			echo "Processed 10 exhibitors, exiting loop.\n";
			break;
		}		
	}
}



$mysqli->close();

