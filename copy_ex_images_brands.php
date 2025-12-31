<?php
 // V1. Copy exhibitor categories and relationship from one blog ID to another

// --- CONFIG ---
define('DB_DEV',  'nhyhnjypce');
define('DB_LIVE', 'qrxjedwcvv');
define('BLOG_FROM', '33');
define('BLOG_TO', '119');

$dev = false;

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
/**
 * Update Exhibitor Post IDs in Postmeta
 * Updates 'ex_images' and 'brands' meta values with new post IDs from wp_119
 */

// Database configuration

// Log file setup
$log_file = __DIR__ . '/postmeta_id_update_log_' . date('Y-m-d_His') . '.txt';
$log_handle = fopen($log_file, 'w');

function write_log($message, $echo = true) {
	global $log_handle;
	$timestamp = date('Y-m-d H:i:s');
	$log_message = "[{$timestamp}] {$message}\n";
	fwrite($log_handle, $log_message);
	if ($echo) {
		echo $log_message;
	}
}

// Connect
$mysqli = new mysqli($dbHost, $dbUser, $dbPass, $current_db);
if ($mysqli->connect_error) {
	write_log("Connection failed: " . $mysqli->connect_error);
	fclose($log_handle);
	die();
}

// Enable error reporting
$mysqli->query("SET SESSION sql_mode = ''");

$dev = false; // Set to true for testing with limited records
$meta_keys_to_update = array('ex_images', 'brands');

write_log("=== Starting Post ID Update in Postmeta ===");
write_log("Log file: {$log_file}");
write_log("Meta keys to process: " . implode(", ", $meta_keys_to_update));
write_log("");

// Statistics
$total_processed = 0;
$total_updated = 0;
$total_errors = 0;
$total_not_found = 0;
$total_already_correct = 0;

// ============================================
// Build ID mapping from wp_33 to wp_119
// ============================================
write_log("STEP 1: Building post ID mapping from blog 33 to blog 119");
write_log("==========================================================");

$id_map = array(); // Maps old post ID (blog 33) to new post ID (blog 119)

// Get all posts from wp_33 that might be referenced
$wp33_query = "
	SELECT ID, post_name, post_type, post_title
	FROM wp_33_posts
	WHERE post_status IN ('publish', 'inherit', 'draft')
	ORDER BY ID
";

$result = $mysqli->query($wp33_query);
if (!$result) {
	write_log("ERROR: Could not fetch posts from wp_33: " . $mysqli->error);
	$mysqli->close();
	fclose($log_handle);
	die();
}

$wp33_posts = $result->fetch_all(MYSQLI_ASSOC);
write_log("Found " . count($wp33_posts) . " posts in blog 33");

$mapped_count = 0;
foreach ($wp33_posts as $post_33) {
	$old_id = $post_33['ID'];
	$post_name = $post_33['post_name'];
	$post_type = $post_33['post_type'];
	
	if (empty($post_name)) {
		continue; // Skip posts without post_name
	}
	
	// Find matching post in wp_119 by post_name and post_type
	$escaped_post_name = $mysqli->real_escape_string($post_name);
	$escaped_post_type = $mysqli->real_escape_string($post_type);
	
	$match_query = "
		SELECT ID 
		FROM wp_119_posts 
		WHERE post_name = '{$escaped_post_name}'
		AND post_type = '{$escaped_post_type}'
		LIMIT 1
	";
	
	$match_result = $mysqli->query($match_query);
	
	if ($match_result && $match_result->num_rows > 0) {
		$match = $match_result->fetch_assoc();
		$new_id = $match['ID'];
		$id_map[$old_id] = $new_id;
		$mapped_count++;
	}
}

write_log("Successfully mapped {$mapped_count} post IDs");
write_log("");

// ============================================
// STEP 2: Update Postmeta Values
// ============================================
write_log("STEP 2: Updating postmeta values");
write_log("=================================");

foreach ($meta_keys_to_update as $meta_key) {
	write_log("Processing meta_key: {$meta_key}");
	write_log("-----------------------------------");
	
	// Get all postmeta entries for this meta_key
	$postmeta_query = "
		SELECT meta_id, post_id, meta_value
		FROM wp_119_postmeta
		WHERE meta_key = '{$meta_key}'
		AND meta_value != ''
		AND meta_value IS NOT NULL
		ORDER BY meta_id
	";
	
	$result = $mysqli->query($postmeta_query);
	
	if (!$result) {
		write_log("  ERROR: Could not fetch postmeta: " . $mysqli->error);
		continue;
	}
	
	$postmeta_entries = $result->fetch_all(MYSQLI_ASSOC);
	write_log("  Found " . count($postmeta_entries) . " postmeta entries");
	write_log("");
	
	$counter = 0;
	
	foreach ($postmeta_entries as $meta) {
		$counter++;
		$total_processed++;
		
		$meta_id = $meta['meta_id'];
		$post_id = $meta['post_id'];
		$old_meta_value = $meta['meta_value'];
		
		// Get the exhibitor post title for logging
		$exhibitor_query = "SELECT post_title FROM wp_119_posts WHERE ID = {$post_id} LIMIT 1";
		$exhibitor_result = $mysqli->query($exhibitor_query);
		$exhibitor_title = 'Unknown';
		if ($exhibitor_result && $exhibitor_result->num_rows > 0) {
			$exhibitor_data = $exhibitor_result->fetch_assoc();
			$exhibitor_title = $exhibitor_data['post_title'];
		}
		
		write_log("  [{$counter}/" . count($postmeta_entries) . "] Processing meta_id: {$meta_id} for exhibitor: {$exhibitor_title} (ID: {$post_id})");
		write_log("    Current meta_value: {$old_meta_value}");
		
		// Check if meta_value is numeric (should be a post ID)
		if (!is_numeric($old_meta_value)) {
			write_log("    WARNING: meta_value is not numeric, skipping");
			write_log("");
			continue;
		}
		
		$old_post_id = (int)$old_meta_value;
		
		// Check if we have a mapping for this old ID
		if (!isset($id_map[$old_post_id])) {
			write_log("    WARNING: No mapping found for old post ID {$old_post_id}");
			
			// Try to find by looking up in wp_33 and matching by post_name
			$wp33_post_query = "
				SELECT post_name, post_type, post_title 
				FROM wp_33_posts 
				WHERE ID = {$old_post_id} 
				LIMIT 1
			";
			$wp33_post_result = $mysqli->query($wp33_post_query);
			
			if ($wp33_post_result && $wp33_post_result->num_rows > 0) {
				$wp33_post = $wp33_post_result->fetch_assoc();
				$old_post_name = $wp33_post['post_name'];
				$old_post_type = $wp33_post['post_type'];
				$old_post_title = $wp33_post['post_title'];
				
				write_log("    Found in wp_33: '{$old_post_title}' (type: {$old_post_type}, slug: {$old_post_name})");
				
				// Search for matching post in wp_119
				$escaped_post_name = $mysqli->real_escape_string($old_post_name);
				$escaped_post_type = $mysqli->real_escape_string($old_post_type);
				
				$find_new_query = "
					SELECT ID, post_title 
					FROM wp_119_posts 
					WHERE post_name = '{$escaped_post_name}'
					AND post_type = '{$escaped_post_type}'
					LIMIT 1
				";
				
				$find_new_result = $mysqli->query($find_new_query);
				
				if ($find_new_result && $find_new_result->num_rows > 0) {
					$new_post = $find_new_result->fetch_assoc();
					$new_post_id = $new_post['ID'];
					$new_post_title = $new_post['post_title'];
					
					write_log("    Found matching post in wp_119: '{$new_post_title}' (ID: {$new_post_id})");
					
					// Add to map for future reference
					$id_map[$old_post_id] = $new_post_id;
				} else {
					write_log("    ERROR: Could not find matching post in wp_119");
					$total_not_found++;
					write_log("");
					continue;
				}
			} else {
				write_log("    ERROR: Could not find post in wp_33 with ID {$old_post_id}");
				$total_not_found++;
				write_log("");
				continue;
			}
		}
		
		$new_post_id = $id_map[$old_post_id];
		
		// Check if the ID is already correct
		if ($old_post_id == $new_post_id) {
			write_log("    ID is already correct (no change needed)");
			$total_already_correct++;
			write_log("");
			continue;
		}
		
		// Get the new post details for logging
		$new_post_query = "SELECT post_title, post_type FROM wp_119_posts WHERE ID = {$new_post_id} LIMIT 1";
		$new_post_result = $mysqli->query($new_post_query);
		$new_post_title = 'Unknown';
		$new_post_type = 'Unknown';
		if ($new_post_result && $new_post_result->num_rows > 0) {
			$new_post_data = $new_post_result->fetch_assoc();
			$new_post_title = $new_post_data['post_title'];
			$new_post_type = $new_post_data['post_type'];
		}
		
		write_log("    Updating: {$old_post_id} -> {$new_post_id} ('{$new_post_title}', type: {$new_post_type})");
		
		// Update the postmeta
		$update_query = "
			UPDATE wp_119_postmeta 
			SET meta_value = '{$new_post_id}'
			WHERE meta_id = {$meta_id}
		";
		
		if ($mysqli->query($update_query)) {
			write_log("    SUCCESS: Updated meta_id {$meta_id}");
			$total_updated++;
		} else {
			write_log("    ERROR: Failed to update: " . $mysqli->error);
			$total_errors++;
		}
		
		write_log("");
		
		// Dev mode limit
		if ($dev && $counter >= 10) {
			write_log("  DEV MODE: Processed 10 entries for {$meta_key}, moving to next meta_key");
			break;
		}
	}
	
	write_log("");
}

// ============================================
// SUMMARY
// ============================================
write_log("");
write_log("=== PROCESS COMPLETE ===");
write_log("========================");
write_log("Meta keys processed: " . implode(", ", $meta_keys_to_update));
write_log("Total entries processed: {$total_processed}");
write_log("Successfully updated: {$total_updated}");
write_log("Already correct (no change): {$total_already_correct}");
write_log("Not found in mapping: {$total_not_found}");
write_log("Errors: {$total_errors}");
write_log("Log file saved: {$log_file}");

// Close connections
$mysqli->close();
fclose($log_handle);

echo "\nLog file saved to: {$log_file}\n";
?>

