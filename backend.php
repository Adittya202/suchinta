<?php
/**
 * WhatsApp Web Clone Backend - Suchinta (MySQL Version)
 * Connects via PDO to database 'suchinta' and handles:
 * - Session and message persistence
 * - Profanity validation & auto-blocking
 * - Safe message logs, count tracking, & threshold-based trigger replies
 */

header('Content-Type: application/json');

$host = '127.0.0.1';
$db   = 'suchinta';
$user = 'root';
$pass = '';
$charset = 'utf8mb4';

$dsn = "mysql:host=$host;dbname=$db;charset=$charset";
$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
];

try {
     $pdo = new PDO($dsn, $user, $pass, $options);
} catch (\PDOException $e) {
     echo json_encode([
         'status' => 'error',
         'reply' => 'Database connection failed: ' . $e->getMessage(),
         'blocked' => false
     ]);
     exit;
}

// 1. Resolve active session from 'chat_session' table (retrieve the first row)
$stmt = $pdo->query("SELECT * FROM chat_session ORDER BY id ASC LIMIT 1");
$session = $stmt->fetch();

if (!$session) {
    // Seed default session if empty
    $target_count = rand(1, 5);
    $pdo->prepare("INSERT INTO chat_session (target_count, current_count, is_blocked) VALUES (?, 0, 0)")
        ->execute([$target_count]);
    
    // Fetch newly created session
    $stmt = $pdo->query("SELECT * FROM chat_session ORDER BY id ASC LIMIT 1");
    $session = $stmt->fetch();
}

// 2. Decode incoming JSON payload
$input = file_get_contents('php://input');
$data = json_decode($input, true);
$message = isset($data['message']) ? trim($data['message']) : '';

if (empty($message)) {
    echo json_encode([
        'status' => 'error',
        'reply' => 'Message content cannot be empty.',
        'blocked' => (bool)$session['is_blocked']
    ]);
    exit;
}

// 3. Custom Commands (Clear Chat, Block, Unblock)
if (strtolower($message) === 'clear') {
    // Delete all records in messages
    $pdo->query("DELETE FROM messages");
    echo json_encode([
        'status' => 'success',
        'reply' => null,
        'blocked' => (bool)$session['is_blocked']
    ]);
    exit;
}

if (strtolower($message) === 'unblock') {
    // Restore chat session
    $pdo->prepare("UPDATE chat_session SET is_blocked = 0, current_count = 0 WHERE id = ?")
        ->execute([$session['id']]);
    
    // Log system record
    $pdo->prepare("INSERT INTO messages (sender, message_text) VALUES ('system', 'Conversation has been unlocked.')")
        ->execute();
        
    echo json_encode([
        'status' => 'success',
        'reply' => 'Conversation has been unlocked. You can now reply to this conversation. 👍',
        'blocked' => false
    ]);
    exit;
}

// 4. State Assessment Check
if ($session['is_blocked']) {
    echo json_encode([
        'status' => 'error',
        'reply' => 'You Cannot Reply to this conversation.',
        'blocked' => true
    ]);
    exit;
}

if (strtolower($message) === 'block') {
    // Block contact
    $pdo->prepare("UPDATE chat_session SET is_blocked = 1 WHERE id = ?")
        ->execute([$session['id']]);
        
    // Log system record
    $pdo->prepare("INSERT INTO messages (sender, message_text) VALUES ('system', 'This conversation is locked.')")
        ->execute();
        
    echo json_encode([
        'status' => 'success',
        'reply' => 'Suchinta has blocked you. You will no longer be able to send messages. 🚫',
        'blocked' => true
    ]);
    exit;
}

// 5. Profanity & Abuse Filter
$blacklist = ['magi', 'mgi', 'whore', 'prostitute', 'khanki', 'bitch', 'slut', 'khanke', 'mage', 'dick', 'dih'];
$containsProfanity = false;
$lowerMessage = strtolower($message);

foreach ($blacklist as $badWord) {
    if (strpos($lowerMessage, $badWord) !== false) {
        $containsProfanity = true;
        break;
    }
}

if ($containsProfanity) {
    // Write offensive message log
    $pdo->prepare("INSERT INTO messages (sender, message_text) VALUES ('user', ?)")
        ->execute([$message]);

    // Update session block status inside database
    $pdo->prepare("UPDATE chat_session SET is_blocked = 1 WHERE id = ?")
        ->execute([$session['id']]);
        
    // Log system record message
    $pdo->prepare("INSERT INTO messages (sender, message_text) VALUES ('system', 'This conversation is locked. You cannot reply.')")
        ->execute();
        
    echo json_encode([
        'status' => 'error',
        'reply' => 'You Cannot Reply to this conversation.',
        'blocked' => true
    ]);
    exit;
}

// Simulate typing lag
usleep(800000); // 0.8s

// 6. Safe Message Counts and Target Replacing Triggers
// Write user clean message
$pdo->prepare("INSERT INTO messages (sender, message_text) VALUES ('user', ?)")
    ->execute([$message]);

// Increment current_count in chat_session
$newCount = $session['current_count'] + 1;
$pdo->prepare("UPDATE chat_session SET current_count = ? WHERE id = ?")
    ->execute([$newCount, $session['id']]);

$targetCount = $session['target_count'];
$replyText = null;

if ($newCount >= $targetCount) {
    // Threshold reached: reply with kindness message strictly exactly: 'you are so kind T_T'
    $replyText = 'you are so kind T_T';
    
    // Log Suchinta's threshold reply
    $pdo->prepare("INSERT INTO messages (sender, message_text) VALUES ('suchinta', ?)")
        ->execute([$replyText]);
        
    // Reset session metrics: current_count back to 0, random target threshold (1 to 5)
    $newTarget = rand(1, 5);
    $pdo->prepare("UPDATE chat_session SET current_count = 0, target_count = ? WHERE id = ?")
        ->execute([$newTarget, $session['id']]);
} else {
    // Suchinta does not reply on intermediate messages
    $replyText = null;
}

// 7. Output dynamic new reply payload
echo json_encode([
    'status' => 'success',
    'reply' => $replyText,
    'blocked' => false
]);
