<?php

$start_time = microtime(true);

// Configuration
// Variables d'environnement des deux bases (source et destination)
$source_host = getenv('SOURCE_POSTGRESQL_ADDON_HOST');
$source_port = getenv('SOURCE_POSTGRESQL_ADDON_PORT');
$source_db = getenv('SOURCE_POSTGRESQL_ADDON_DB');
$source_user = getenv('SOURCE_POSTGRESQL_ADDON_USER');
$source_pass = getenv('SOURCE_POSTGRESQL_ADDON_PASSWORD');

$dest_host = getenv('DEST_POSTGRESQL_ADDON_HOST');
$dest_port = getenv('DEST_POSTGRESQL_ADDON_PORT');
$dest_db = getenv('DEST_POSTGRESQL_ADDON_DB');
$dest_user = getenv('DEST_POSTGRESQL_ADDON_USER');
$dest_pass = getenv('DEST_POSTGRESQL_ADDON_PASSWORD');

$tables = array('table1', 'table2');
$num_workers = 2;

log_msg("[START] Demarrage du restore (batch mode)");
log_msg("[CONFIG] Nombre de workers: " . $num_workers);

if (!extension_loaded('pcntl')) {
    log_msg("[WARN] pcntl non disponible, mode single-threaded");
    $num_workers = 1;
}

// Diviser les tables entre les workers
$chunk_size = ceil(count($tables) / $num_workers);
$table_chunks = array_chunk($tables, $chunk_size);

$pids = array();

// Fork les workers
for ($i = 0; $i < $num_workers; $i++) {
    if (!isset($table_chunks[$i])) break;
    
    $pid = pcntl_fork();
    
    if ($pid === -1) {
        log_msg("[ERROR] Erreur fork");
        exit(1);
    } elseif ($pid === 0) {
        // Worker child process
        log_msg("[WORKER " . $i . "] Demarrage, tables: " . implode(', ', $table_chunks[$i]));
        
        $source_conn = pg_connect(sprintf(
            "host=%s port=%s dbname=%s user=%s password=%s",
            $source_host, $source_port, $source_db, $source_user, $source_pass
        ));
        
        $dest_conn = pg_connect(sprintf(
            "host=%s port=%s dbname=%s user=%s password=%s",
            $dest_host, $dest_port, $dest_db, $dest_user, $dest_pass
        ));
        
        if (!$source_conn || !$dest_conn) {
            log_msg("[WORKER " . $i . "] [ERROR] Erreur connexion");
            exit(1);
        }
        
        // Traiter les tables assignees
        foreach ($table_chunks[$i] as $table) {
            log_msg("[WORKER " . $i . "] Streaming " . $table);
            stream_table_batch($source_conn, $dest_conn, $table, $i);
        }
        
        pg_close($source_conn);
        pg_close($dest_conn);
        
        log_msg("[WORKER " . $i . "] [OK] Termine");
        exit(0);
    } else {
        // Parent process
        $pids[] = $pid;
    }
}

// Attendre tous les workers
$failed = 0;
foreach ($pids as $pid) {
    $status = 0;
    pcntl_waitpid($pid, $status);
    if (!pcntl_wifexited($status) || pcntl_wexitstatus($status) !== 0) {
        $failed++;
    }
}

$elapsed = round(microtime(true) - $start_time, 2);

if ($failed === 0) {
    log_msg("[SUCCESS] Restore complet en " . $elapsed . "s (avec " . $num_workers . " workers)");
    exit(0);
} else {
    log_msg("[ERROR] " . $failed . " workers ont echoue");
    exit(1);
}

/**
 * Stream une table avec batch INSERT (50k lignes par requete)
 */
function stream_table_batch($source_conn, $dest_conn, $table, $worker_id = 0) {
    $batch_size = 75000; //à changer selon la mémoire dispo et la taille des lignes (entre 50k et 100k)
    $offset = 0;
    $total_rows = 0;
    $start_time = microtime(true);
    $last_log = $start_time;
    
    // Recuperer la structure
    $struct = pg_query($source_conn, "SELECT * FROM " . $table . " LIMIT 0");
    if (!$struct) {
        log_msg("[W" . $worker_id . "] [ERROR] Erreur structure: " . pg_last_error($source_conn));
        return;
    }
    
    $num_fields = pg_num_fields($struct);
    $fields = array();
    for ($i = 0; $i < $num_fields; $i++) {
        $fields[] = pg_field_name($struct, $i);
    }
    
    $columns = implode(', ', $fields);
    
    // Creer la table en destination
    pg_query($dest_conn, "DROP TABLE IF EXISTS " . $table . " CASCADE");
    
    $field_defs = array();
    foreach ($fields as $f) {
        $field_defs[] = $f . " TEXT";
    }
    $create_sql = "CREATE TABLE IF NOT EXISTS " . $table . " (" . implode(', ', $field_defs) . ")";
    $create_result = pg_query($dest_conn, $create_sql);
    
    if (!$create_result) {
        log_msg("[W" . $worker_id . "] [ERROR] Erreur CREATE TABLE: " . pg_last_error($dest_conn));
        return;
    }
    
    log_msg("[W" . $worker_id . "] Table creee");
    
    // Streamer par batch
    while (true) {
        $result = pg_query($source_conn, "SELECT " . $columns . " FROM " . $table . " LIMIT " . $batch_size . " OFFSET " . $offset);
        if (!$result) {
            log_msg("[W" . $worker_id . "] [ERROR] Erreur query: " . pg_last_error($source_conn));
            return;
        }
        
        $num_rows = pg_num_rows($result);
        if ($num_rows === 0) break;
        
        // Construire UN INSERT avec plusieurs rows
        $all_values = array();
        while ($row = pg_fetch_assoc($result)) {
            $values = array();
            foreach ($row as $val) {
                if ($val === null) {
                    $values[] = 'NULL';
                } else {
                    $escaped = pg_escape_string($dest_conn, $val);
                    $values[] = "'" . $escaped . "'";
                }
            }
            $all_values[] = "(" . implode(', ', $values) . ")";
        }
        
        // UN SEUL INSERT pour tout le batch
        if (count($all_values) > 0) {
            $insert_sql = "INSERT INTO " . $table . " (" . $columns . ") VALUES " . implode(', ', $all_values);
            $insert_result = pg_query($dest_conn, $insert_sql);
            
            if (!$insert_result) {
                log_msg("[W" . $worker_id . "] [ERROR] Erreur INSERT: " . pg_last_error($dest_conn));
                return;
            }
            
            $total_rows += count($all_values);
        }
        
        $offset += $batch_size;
        
        // Log progressif
        $elapsed = microtime(true) - $start_time;
        if (microtime(true) - $last_log >= 5) {
            $rate = round($total_rows / $elapsed, 0);
            log_msg("[W" . $worker_id . "] [PROGRESS] " . $total_rows . " lignes (" . $rate . "/sec) - " . $table);
            $last_log = microtime(true);
        }
    }
    
    $elapsed = round(microtime(true) - $start_time, 2);
    $rate = round($total_rows / $elapsed, 0);
    log_msg("[W" . $worker_id . "] [OK] " . $table . ": " . $total_rows . " lignes en " . $elapsed . "s (" . $rate . "/sec)");
}

function log_msg($msg) {
    $timestamp = date('Y-m-d H:i:s');
    echo "[" . $timestamp . "] " . $msg . "\n";
    flush();
}

?>
