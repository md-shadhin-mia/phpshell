<?php
session_start();
header('Content-Type: application/json');

// Ensure only POST requests are accepted
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    die(json_encode(['error' => 'Method not allowed']));
}

// Validate CSRF token
// if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'])) {
//     http_response_code(403);
//     die(json_encode(['error' => 'Invalid CSRF token']));
// }

$action = $_POST['action'] ?? '';
$command = $_POST['command'] ?? '';

// Define whitelisted commands and their allowed arguments
const ALLOWED_COMMANDS = [
    'ls' => ['-l', '-a', '--help'],
    'whoami' => [],
    'date' => ['+%Y-%m-%d', '+%H:%M:%S'],
    'pwd' => [],
    'echo' => ['*']  // Special case handled separately
];

/**
 * Validates if a command and its arguments are allowed
 * @param string $command The full command string
 * @return array|false Returns sanitized command array or false if invalid
 */
function validateCommand(string $command): array|false {
    $commandParts = explode(" ", trim($command));
    $cmd = $commandParts[0];
    $args = array_slice($commandParts, 1);
    
    // Check if base command is allowed
    if (!array_key_exists($cmd, ALLOWED_COMMANDS)) {
        return false;
    }
    
    // Special handling for echo command
    if ($cmd === 'echo') {
        // Sanitize echo arguments
        $args = array_map(function($arg) {
            return escapeshellarg(strip_tags($arg));
        }, $args);
        return ['cmd' => $cmd, 'args' => $args];
    }
    
    // Validate arguments for other commands
    foreach ($args as $arg) {
        if (!in_array($arg, ALLOWED_COMMANDS[$cmd], true)) {
            return false;
        }
    }
    
    return ['cmd' => $cmd, 'args' => $args];
}

/**
 * Executes a command safely and returns its output
 * @param array $commandData Validated command data
 * @return array Result array with output or error
 */
function executeCommand(array $commandData): array {
    $cmd = $commandData['cmd'];
    $args = $commandData['args'];
    
    // Build safe command string
    $safeCommand = escapeshellcmd($cmd) . ' ' . implode(' ', array_map('escapeshellarg', $args));
    
    // Set up process
    $descriptors = [
        0 => ['pipe', 'r'],  // stdin
        1 => ['pipe', 'w'],  // stdout
        2 => ['pipe', 'w']   // stderr
    ];
    
    // Set execution time limit
    set_time_limit(30);
    
    $process = proc_open($safeCommand, $descriptors, $pipes, '/tmp');
    
    if (!is_resource($process)) {
        return ['error' => 'Failed to execute command'];
    }
    
    // Set pipes to non-blocking mode
    stream_set_blocking($pipes[1], false);
    stream_set_blocking($pipes[2], false);
    
    $output = '';
    $error = '';
    $startTime = time();
    
    // Read output with timeout
    while (true) {
        $read = [$pipes[1], $pipes[2]];
        $write = null;
        $except = null;
        
        if (stream_select($read, $write, $except, 1)) {
            foreach ($read as $pipe) {
                if ($pipe === $pipes[1]) {
                    $output .= fread($pipe, 4096);
                } else {
                    $error .= fread($pipe, 4096);
                }
            }
        }
        
        // Check if process has finished or timeout reached
        $status = proc_get_status($process);
        if (!$status['running'] || (time() - $startTime) >= 25) {
            break;
        }
    }
    
    // Clean up
    foreach ($pipes as $pipe) {
        fclose($pipe);
    }
    
    // Force terminate if still running
    if ($status['running']) {
        proc_terminate($process);
    }
    
    proc_close($process);
    
    return [
        'output' => $output,
        'error' => $error,
        'timeout' => (time() - $startTime) >= 25
    ];
}

try {
    switch ($action) {
        case 'start':
            if (empty($command)) {
                throw new Exception('Command is required');
            }
            
            $validatedCommand = validateCommand($command);
            if ($validatedCommand === false) {
                throw new Exception('Invalid command or arguments');
            }
            
            $result = executeCommand($validatedCommand);
            echo json_encode($result);
            break;
            
        case 'terminate':
            if (!empty($_SESSION['process']) && is_resource($_SESSION['process']['resource'])) {
                proc_terminate($_SESSION['process']['resource']);
                foreach ($_SESSION['process']['pipes'] as $pipe) {
                    if (is_resource($pipe)) {
                        fclose($pipe);
                    }
                }
                proc_close($_SESSION['process']['resource']);
                unset($_SESSION['process']);
                echo json_encode(['message' => 'Process terminated successfully']);
            } else {
                echo json_encode(['error' => 'No running process to terminate']);
            }
            break;
            
        default:
            throw new Exception('Invalid action');
    }
} catch (Exception $e) {
    http_response_code(400);
    echo json_encode(['error' => $e->getMessage()]);
}
?>