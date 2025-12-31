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
 * Copy Exhibitor Taxonomies from Blog 33 to Blog 119
 * Copies 'hall' and 'category' taxonomy terms and their relationships
 */

// Log file setup
$log_file = __DIR__ . '/taxonomy_copy_log_' . date('Y-m-d_His') . '.txt';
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
$taxonomies_to_copy = array('hall', 'category');

write_log("=== Starting Taxonomy Copy Process ===");
write_log("Log file: {$log_file}");
write_log("");

// ============================================
// STEP 1: Copy Terms and Term Taxonomy
// ============================================
write_log("STEP 1: Copying taxonomy structure from blog 33 to blog 119");
write_log("===========================================================");

$term_id_map = array(); // Maps old term_id (blog 33) to new term_id (blog 119)
$term_taxonomy_id_map = array(); // Maps old term_taxonomy_id to new term_taxonomy_id

foreach ($taxonomies_to_copy as $taxonomy) {
	write_log("Processing taxonomy: {$taxonomy}");
	
	// Get all terms for this taxonomy from blog 33
	$query = "
		SELECT DISTINCT t.term_id, t.name, t.slug, t.term_group,
			   tt.term_taxonomy_id, tt.description, tt.parent, tt.count
		FROM wp_33_terms t
		INNER JOIN wp_33_term_taxonomy tt ON t.term_id = tt.term_id
		WHERE tt.taxonomy = '{$taxonomy}'
		ORDER BY tt.parent ASC, t.term_id ASC
	";
	
	$result = $mysqli->query($query);
	if (!$result) {
		write_log("  ERROR fetching terms: " . $mysqli->error);
		continue;
	}
	
	$terms = $result->fetch_all(MYSQLI_ASSOC);
	write_log("  Found " . count($terms) . " terms in taxonomy '{$taxonomy}'");
	
	foreach ($terms as $term) {
		$old_term_id = $term['term_id'];
		$old_tt_id = $term['term_taxonomy_id'];
		$name = $mysqli->real_escape_string($term['name']);
		$slug = $mysqli->real_escape_string($term['slug']);
		$term_group = (int)$term['term_group'];
		$description = $mysqli->real_escape_string($term['description']);
		$parent = (int)$term['parent'];
		
		// Check if term already exists in blog 119 by slug
		$check_query = "SELECT term_id FROM wp_119_terms WHERE slug = '{$slug}' LIMIT 1";
		$check_result = $mysqli->query($check_query);
		
		if ($check_result && $check_result->num_rows > 0) {
			// Term exists, get the existing term_id
			$existing = $check_result->fetch_assoc();
			$new_term_id = $existing['term_id'];
			write_log("    Term '{$name}' already exists (term_id: {$old_term_id} -> {$new_term_id})");
		} else {
			// Insert new term
			$insert_term = "
				INSERT INTO wp_119_terms (name, slug, term_group)
				VALUES ('{$name}', '{$slug}', {$term_group})
			";
			
			if ($mysqli->query($insert_term)) {
				$new_term_id = $mysqli->insert_id;
				write_log("    Created term '{$name}' (term_id: {$old_term_id} -> {$new_term_id})");
			} else {
				write_log("    ERROR creating term '{$name}': " . $mysqli->error);
				continue;
			}
		}
		
		// Map old term ID to new term ID
		$term_id_map[$old_term_id] = $new_term_id;
		
		// Map parent if it was already processed
		$new_parent = 0;
		if ($parent > 0 && isset($term_id_map[$parent])) {
			$new_parent = $term_id_map[$parent];
		}
		
		// Check if term_taxonomy entry exists
		$check_tt_query = "
			SELECT term_taxonomy_id FROM wp_119_term_taxonomy 
			WHERE term_id = {$new_term_id} AND taxonomy = '{$taxonomy}'
			LIMIT 1
		";
		$check_tt_result = $mysqli->query($check_tt_query);
		
		if ($check_tt_result && $check_tt_result->num_rows > 0) {
			// Term taxonomy exists, update it
			$existing_tt = $check_tt_result->fetch_assoc();
			$new_tt_id = $existing_tt['term_taxonomy_id'];
			
			$update_tt = "
				UPDATE wp_119_term_taxonomy 
				SET description = '{$description}', parent = {$new_parent}
				WHERE term_taxonomy_id = {$new_tt_id}
			";
			$mysqli->query($update_tt);
			write_log("      Updated term_taxonomy (tt_id: {$old_tt_id} -> {$new_tt_id})");
		} else {
			// Insert new term_taxonomy
			$insert_tt = "
				INSERT INTO wp_119_term_taxonomy (term_id, taxonomy, description, parent, count)
				VALUES ({$new_term_id}, '{$taxonomy}', '{$description}', {$new_parent}, 0)
			";
			
			if ($mysqli->query($insert_tt)) {
				$new_tt_id = $mysqli->insert_id;
				write_log("      Created term_taxonomy (tt_id: {$old_tt_id} -> {$new_tt_id})");
			} else {
				write_log("      ERROR creating term_taxonomy: " . $mysqli->error);
				continue;
			}
		}
		
		// Map old term_taxonomy_id to new term_taxonomy_id
		$term_taxonomy_id_map[$old_tt_id] = $new_tt_id;
		
		// Copy term meta
		$meta_query = "
			SELECT meta_key, meta_value 
			FROM wp_33_termmeta 
			WHERE term_id = {$old_term_id}
		";
		$meta_result = $mysqli->query($meta_query);
		
		if ($meta_result && $meta_result->num_rows > 0) {
			$meta_count = 0;
			while ($meta = $meta_result->fetch_assoc()) {
				$meta_key = $mysqli->real_escape_string($meta['meta_key']);
				$meta_value = $mysqli->real_escape_string($meta['meta_value']);
				
				// Check if meta already exists
				$check_meta = "
					SELECT meta_id FROM wp_119_termmeta 
					WHERE term_id = {$new_term_id} AND meta_key = '{$meta_key}'
					LIMIT 1
				";
				$check_meta_result = $mysqli->query($check_meta);
				
				if ($check_meta_result && $check_meta_result->num_rows > 0) {
					// Update existing meta
					$update_meta = "
						UPDATE wp_119_termmeta 
						SET meta_value = '{$meta_value}'
						WHERE term_id = {$new_term_id} AND meta_key = '{$meta_key}'
					";
					$mysqli->query($update_meta);
				} else {
					// Insert new meta
					$insert_meta = "
						INSERT INTO wp_119_termmeta (term_id, meta_key, meta_value)
						VALUES ({$new_term_id}, '{$meta_key}', '{$meta_value}')
					";
					$mysqli->query($insert_meta);
				}
				$meta_count++;
			}
			write_log("      Copied {$meta_count} term meta entries");
		}
	}
	write_log("");
}

write_log("Term ID mapping created: " . count($term_id_map) . " terms mapped");
write_log("");

// ============================================
// STEP 2: Copy Term Relationships for Exhibitors
// ============================================
write_log("STEP 2: Copying exhibitor term relationships");
write_log("============================================");

// Get all exhibitor posts from blog 119
$result = $mysqli->query("
	SELECT ID, post_title, post_name 
	FROM wp_119_posts 
	WHERE post_type='exhibitors' 
	AND post_status IN ('publish', 'draft')
	ORDER BY ID
");

if (!$result) {
	write_log("ERROR: Could not fetch exhibitors from blog 119: " . $mysqli->error);
} else {
	$exhibitors_119 = $result->fetch_all(MYSQLI_ASSOC);
	write_log("Found " . count($exhibitors_119) . " exhibitor posts in blog 119");
	write_log("");
	
	$counter = 0;
	$matched_count = 0;
	$relationships_created = 0;
	
	foreach ($exhibitors_119 as $exhibitor_119) {
		$counter++;
		$exhibitor_id_119 = $exhibitor_119['ID'];
		$exhibitor_slug = $exhibitor_119['post_name'];
		$exhibitor_title = $exhibitor_119['post_title'];
		
		write_log("Processing [{$counter}/" . count($exhibitors_119) . "] Exhibitor: {$exhibitor_title} (ID: {$exhibitor_id_119}, slug: {$exhibitor_slug})");
		
		// Find matching exhibitor in blog 33 by slug
		$escaped_slug = $mysqli->real_escape_string($exhibitor_slug);
		$match_query = "
			SELECT ID 
			FROM wp_33_posts 
			WHERE post_name = '{$escaped_slug}' 
			AND post_type = 'exhibitors'
			LIMIT 1
		";
		
		$match_result = $mysqli->query($match_query);
		
		if (!$match_result || $match_result->num_rows == 0) {
			write_log("  No matching exhibitor found in blog 33 with slug '{$exhibitor_slug}'");
			write_log("");
			continue;
		}
		
		$exhibitor_33 = $match_result->fetch_assoc();
		$exhibitor_id_33 = $exhibitor_33['ID'];
		$matched_count++;
		
		write_log("  Matched with blog 33 exhibitor ID: {$exhibitor_id_33}");
		
		// Get term relationships from blog 33
		$relationships_query = "
			SELECT tr.term_taxonomy_id, tt.taxonomy, t.name, t.slug
			FROM wp_33_term_relationships tr
			INNER JOIN wp_33_term_taxonomy tt ON tr.term_taxonomy_id = tt.term_taxonomy_id
			INNER JOIN wp_33_terms t ON tt.term_id = t.term_id
			WHERE tr.object_id = {$exhibitor_id_33}
			AND tt.taxonomy IN ('" . implode("','", $taxonomies_to_copy) . "')
		";
		
		$relationships_result = $mysqli->query($relationships_query);
		
		if (!$relationships_result || $relationships_result->num_rows == 0) {
			write_log("  No term relationships found in blog 33");
			write_log("");
			continue;
		}
		
		$relationships = $relationships_result->fetch_all(MYSQLI_ASSOC);
		write_log("  Found " . count($relationships) . " term relationship(s) in blog 33");
		
		foreach ($relationships as $relationship) {
			$old_tt_id = $relationship['term_taxonomy_id'];
			$taxonomy = $relationship['taxonomy'];
			$term_name = $relationship['name'];
			$term_slug = $relationship['slug'];
			
			// Find the corresponding term_taxonomy_id in blog 119
			if (!isset($term_taxonomy_id_map[$old_tt_id])) {
				// Try to find by slug if not in map
				$escaped_term_slug = $mysqli->real_escape_string($term_slug);
				$find_tt_query = "
					SELECT tt.term_taxonomy_id 
					FROM wp_119_term_taxonomy tt
					INNER JOIN wp_119_terms t ON tt.term_id = t.term_id
					WHERE t.slug = '{$escaped_term_slug}'
					AND tt.taxonomy = '{$taxonomy}'
					LIMIT 1
				";
				$find_tt_result = $mysqli->query($find_tt_query);
				
				if ($find_tt_result && $find_tt_result->num_rows > 0) {
					$found_tt = $find_tt_result->fetch_assoc();
					$new_tt_id = $found_tt['term_taxonomy_id'];
				} else {
					write_log("    WARNING: Could not find term '{$term_name}' (slug: {$term_slug}) in blog 119");
					continue;
				}
			} else {
				$new_tt_id = $term_taxonomy_id_map[$old_tt_id];
			}
			
			// Check if relationship already exists
			$check_rel_query = "
				SELECT * FROM wp_119_term_relationships 
				WHERE object_id = {$exhibitor_id_119} 
				AND term_taxonomy_id = {$new_tt_id}
			";
			$check_rel_result = $mysqli->query($check_rel_query);
			
			if ($check_rel_result && $check_rel_result->num_rows > 0) {
				write_log("    Relationship already exists: {$term_name} ({$taxonomy})");
			} else {
				// Create new relationship
				$insert_rel = "
					INSERT INTO wp_119_term_relationships (object_id, term_taxonomy_id, term_order)
					VALUES ({$exhibitor_id_119}, {$new_tt_id}, 0)
				";
				
				if ($mysqli->query($insert_rel)) {
					write_log("    Created relationship: {$term_name} ({$taxonomy})");
					$relationships_created++;
					
					// Update term count
					$mysqli->query("
						UPDATE wp_119_term_taxonomy 
						SET count = count + 1 
						WHERE term_taxonomy_id = {$new_tt_id}
					");
				} else {
					write_log("    ERROR creating relationship: " . $mysqli->error);
				}
			}
		}
		
		write_log("");
		
		// Dev mode limit
		if ($dev && $counter >= 10) {
			write_log("DEV MODE: Processed 10 exhibitors, exiting loop.");
			break;
		}
	}
}

// ============================================
// SUMMARY
// ============================================
write_log("");
write_log("=== PROCESS COMPLETE ===");
write_log("========================");
write_log("Taxonomies processed: " . implode(", ", $taxonomies_to_copy));
write_log("Terms copied/updated: " . count($term_id_map));
write_log("Exhibitors matched: {$matched_count}");
write_log("Relationships created: {$relationships_created}");
write_log("Log file saved: {$log_file}");

// Close connections
$mysqli->close();
fclose($log_handle);

echo "\nLog file saved to: {$log_file}\n";
?>
