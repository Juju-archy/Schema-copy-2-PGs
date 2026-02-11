<?php

http_response_code(200);
header('Content-Type: application/json');

echo json_encode([
    'status' => 'ok',
    'message' => 'Test restore app running',
    'run_script' => 'Execute: php /app/scripts/test_restore.php'
]);

?>
