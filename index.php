<?php
/**
 * WhatsApp Web Clone - Single Room Messaging Interface (MySQL DB-backed)
 * Replicates WhatsApp Web's premium, responsive design.
 */
session_start();

$host = 'sql105.infinityfree.com';
$db   = 'if0_41985062_suchinta';
$user = 'if0_41985062';
$pass = 'credittransfer';
$charset = 'utf8mb4';

$dsn = "mysql:host=$host;dbname=$db;charset=$charset";
$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
];

$isBlocked = false;
$historicalMessages = [];

try {
     $pdo = new PDO($dsn, $user, $pass, $options);
     
     // 1. Resolve active session
     $stmt = $pdo->query("SELECT * FROM chat_session ORDER BY id ASC LIMIT 1");
     $session = $stmt->fetch();
     
     if (!$session) {
         // Auto-seed active session
         $target_count = rand(1, 5);
         $pdo->prepare("INSERT INTO chat_session (target_count, current_count, is_blocked) VALUES (?, 0, 0)")
             ->execute([$target_count]);
             
         $stmt = $pdo->query("SELECT * FROM chat_session ORDER BY id ASC LIMIT 1");
         $session = $stmt->fetch();
     }
     
     $isBlocked = (bool)$session['is_blocked'];
     
     // 2. Fetch all historical messages
     $stmt = $pdo->query("SELECT * FROM messages ORDER BY id ASC");
     $historicalMessages = $stmt->fetchAll();
     
     // 3. Pre-seed default interactive starters if table is fresh/empty
     if (empty($historicalMessages)) {
         $welcomeMsgs = [
             ['sender' => 'suchinta', 'message_text' => 'Hey there! Welcome to the Suchinta messaging portal. How can I help you today? 👋'],
             ['sender' => 'user', 'message_text' => 'Hi Suchinta! Just checking out this stunning new interface.'],
             ['sender' => 'suchinta', 'message_text' => "It looks absolutely gorgeous, doesn't it? Try chatting with me, or type 'block' to see the blocked state in action! 🔐"]
         ];
         $insertStmt = $pdo->prepare("INSERT INTO messages (sender, message_text) VALUES (?, ?)");
         foreach ($welcomeMsgs as $msg) {
             $insertStmt->execute([$msg['sender'], $msg['message_text']]);
         }
         
         // Re-fetch seeded starters
         $stmt = $pdo->query("SELECT * FROM messages ORDER BY id ASC");
         $historicalMessages = $stmt->fetchAll();
     }
     
} catch (\PDOException $e) {
     // Graceful UI fallback on db connection errors
     $isBlocked = false;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>WhatsApp Web - Suchinta</title>
    
    <!-- Premium Google Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700&family=Plus+Jakarta+Sans:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    
    <style>
        /* Modern CSS Design System */
        :root {
            --wa-teal-dark: #075E54;
            --wa-teal-light: #128C7E;
            --wa-green: #25D366;
            --wa-green-send: #00a884;
            --wa-green-bubble: #dcf8c6;
            --wa-white-bubble: #ffffff;
            --wa-bg-beige: #efeae2;
            --wa-text-primary: #111b21;
            --wa-text-secondary: #667781;
            --wa-text-meta: #8696a0;
            --wa-footer-bg: #f0f2f5;
            --wa-border-color: #e9edef;
            --font-family: 'Plus Jakarta Sans', 'Outfit', -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
        }

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            font-family: var(--font-family);
            background-color: #efeae2; /* Consistent Beige value across entire screen */
            height: 100vh;
            width: 100vw;
            display: flex;
            justify-content: center;
            align-items: center;
            overflow: hidden;
            -webkit-font-smoothing: antialiased;
        }

        /* Responsive Container */
        .app-container {
            width: 100%;
            height: 100%;
            display: flex;
            flex-direction: column;
            background-color: #ffffff;
            position: relative;
            border-radius: 0; /* Remove border-radius constraints */
            box-shadow: none; /* Remove box-shadow constraints */
            overflow: hidden;
        }

        /* Desktop border frame simulation removed for absolute 100% width and 100vh height */
        @media (min-width: 1440px) {
            body {
                background-color: #efeae2;
            }
            .app-container {
                width: 100%;
                height: 100vh;
                border-radius: 0;
            }
        }

        /* --- HEADER STYLES --- */
        .chat-header {
            height: 62px;
            background-color: var(--wa-teal-dark);
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 0 16px;
            color: #ffffff;
            z-index: 10;
            box-shadow: 0 2px 5px rgba(0,0,0,0.12);
        }

        .header-left {
            display: flex;
            align-items: center;
            gap: 14px;
            cursor: pointer;
        }

        .avatar-container {
            position: relative;
            width: 44px;
            height: 44px;
            border-radius: 50%;
            background-color: #54656f; /* Sleek solid dark gray background */
            display: flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;
            border: 1.5px solid rgba(255, 255, 255, 0.35);
            box-shadow: 0 1px 3px rgba(0,0,0,0.1);
            transition: transform 0.2s ease;
        }

        .avatar-container:hover {
            transform: scale(1.03);
        }

        .default-avatar-icon {
            position: absolute;
            color: #ffffff;
            opacity: 0.65;
            display: flex;
            align-items: center;
            justify-content: center;
            width: 100%;
            height: 100%;
        }

        .avatar-img {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            object-fit: cover;
            opacity: 0; /* hidden until loaded cleanly */
            transition: opacity 0.2s ease;
            z-index: 2;
        }

        .profile-details {
            display: flex;
            flex-direction: column;
        }

        .contact-name {
            font-size: 18px; /* Increased from 15.5px for zoom readability */
            font-weight: 600;
            color: #ffffff;
            letter-spacing: 0.1px;
        }

        .contact-status {
            font-size: 13.5px; /* Increased from 12px for zoom readability */
            color: #d1f4ec;
            display: flex;
            align-items: center;
            gap: 5px;
            transition: all 0.35s ease;
        }

        .contact-status.typing {
            color: #ffffff;
            font-weight: 600;
            font-style: italic;
        }

        .status-dot {
            width: 7px;
            height: 7px;
            background-color: var(--wa-green);
            border-radius: 50%;
            display: inline-block;
            box-shadow: 0 0 6px var(--wa-green);
            animation: pulse-green 2s infinite;
        }

        @keyframes pulse-green {
            0% {
                transform: scale(0.95);
                box-shadow: 0 0 0 0 rgba(37, 211, 102, 0.7);
            }
            70% {
                transform: scale(1);
                box-shadow: 0 0 0 5px rgba(37, 211, 102, 0);
            }
            100% {
                transform: scale(0.95);
                box-shadow: 0 0 0 0 rgba(37, 211, 102, 0);
            }
        }

        .header-actions {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .header-btn {
            background: none;
            border: none;
            color: #ffffff;
            cursor: pointer;
            width: 38px;
            height: 38px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 50%;
            transition: background-color 0.2s ease;
            position: relative;
        }

        .header-btn:hover {
            background-color: rgba(255, 255, 255, 0.1);
        }

        .header-btn svg {
            width: 22px;
            height: 22px;
            fill: currentColor;
        }

        /* Dropdown Menu */
        .menu-dropdown {
            position: absolute;
            top: 54px;
            right: 12px;
            background-color: #ffffff;
            border-radius: 6px;
            box-shadow: 0 4px 16px rgba(0,0,0,0.15);
            width: 180px;
            display: none;
            flex-direction: column;
            z-index: 100;
            overflow: hidden;
            animation: menuFadeIn 0.2s cubic-bezier(0.1, 0.8, 0.3, 1) forwards;
        }

        @keyframes menuFadeIn {
            from {
                opacity: 0;
                transform: scale(0.95) translateY(-5px);
            }
            to {
                opacity: 1;
                transform: scale(1) translateY(0);
            }
        }

        .menu-dropdown.show {
            display: flex;
        }

        .dropdown-item {
            padding: 12px 16px;
            font-size: 14.5px;
            color: var(--wa-text-primary);
            text-align: left;
            background: none;
            border: none;
            cursor: pointer;
            transition: background-color 0.15s ease;
            font-family: inherit;
        }

        .dropdown-item:hover {
            background-color: #f5f6f6;
        }

        /* --- CHAT AREA STYLES --- */
        .chat-body {
            flex: 1;
            overflow-y: auto;
            background-color: var(--wa-bg-beige);
            background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='60' height='60' viewBox='0 0 60 60'%3E%3Cpath d='M9 15c.6 0 1-.4 1-1V5c0-.6-.4-1-1-1s-1 .4-1 1v9c0 .6.4 1 1 1zm22 0c.6 0 1-.4 1-1V5c0-.6-.4-1-1-1s-1 .4-1 1v9c0 .6.4 1 1 1zm22 0c.6 0 1-.4 1-1V5c0-.6-.4-1-1-1s-1 .4-1 1v9c0 .6.4 1 1 1zM9 45c.6 0 1-.4 1-1v-9c0-.6-.4-1-1-1s-1 .4-1 1v9c0 .6.4 1 1 1zm22 0c.6 0 1-.4 1-1v-9c0-.6-.4-1-1-1s-1 .4-1 1v9c0 .6.4 1 1 1zm22 0c.6 0 1-.4 1-1v-9c0-.6-.4-1-1-1s-1 .4-1 1v9c0 .6.4 1 1 1zM20 24c0 .6-.4 1-1 1H5c-.6 0-1-.4-1-1s.4-1 1-1h14c.6 0 1 .4 1 1zm30 0c0 .6-.4 1-1 1H35c-.6 0-1-.4-1-1s.4-1 1-1h14c.6 0 1 .4 1 1zM20 54c0 .6-.4 1-1 1H5c-.6 0-1-.4-1-1s.4-1 1-1h14c.6 0 1 .4 1 1zm30 0c0 .6-.4 1-1 1H35c-.6 0-1-.4-1-1s.4-1 1-1h14c.6 0 1 .4 1 1zM15 9h-9c-.6 0-1 .4-1 1v9c0 .6.4 1 1 1h9c.6 0 1-.4 1-1v-9c0-.6-.4-1-1-1zm22 0h-9c-.6 0-1 .4-1 1v9c0 .6.4 1 1 1h9c.6 0 1-.4 1-1v-9c0-.6-.4-1-1-1zm22 0h-9c-.6 0-1 .4-1 1v9c0 .6.4 1 1 1h9c.6 0 1-.4 1-1v-9c0-.6-.4-1-1-1zM15 39h-9c-.6 0-1 .4-1 1v9c0 .6.4 1 1 1h9c.6 0 1-.4 1-1v-9c0-.6-.4-1-1-1zm22 0h-9c-.6 0-1 .4-1 1v9c0 .6.4 1 1 1h9c.6 0 1-.4 1-1v-9c0-.6-.4-1-1-1zm22 0h-9c-.6 0-1 .4-1 1v9c0 .6.4 1 1 1h9c.6 0 1-.4 1-1v-9c0-.6-.4-1-1-1z' fill='%23b4aba1' fill-opacity='0.06' fill-rule='evenodd'/%3E%3C/svg%3E");
            padding: 20px 24px;
            display: flex;
            flex-direction: column;
            gap: 6px;
            scroll-behavior: smooth;
        }

        /* Message wrappers */
        .message-row {
            display: flex;
            width: 100%;
            margin-bottom: 3px;
        }

        .message-row.row-outgoing {
            justify-content: flex-end;
        }

        .message-row.row-incoming {
            justify-content: flex-start;
        }

        /* Bubble core */
        .message-bubble {
            max-width: 75%; /* Optimized to 75% for reading comfort */
            min-width: 80px;
            padding: 6px 12px 6px 12px;
            font-size: 16px; /* Increased to 16px for zoom readability */
            line-height: 1.45;
            position: relative;
            box-shadow: 0 1px 0.5px rgba(0,0,0,0.13);
            word-wrap: break-word;
            display: flex;
            flex-direction: column;
            border-radius: 8.5px;
            animation: bubbleAnim 0.18s cubic-bezier(0.1, 0.8, 0.3, 1) forwards;
            transform-origin: top;
        }

        @keyframes bubbleAnim {
            from {
                opacity: 0;
                transform: scale(0.96) translateY(5px);
            }
            to {
                opacity: 1;
                transform: scale(1) translateY(0);
            }
        }

        /* Outgoing message style */
        .message-bubble.outgoing {
            background-color: var(--wa-green-bubble);
            color: var(--wa-text-primary);
            border-top-right-radius: 0px;
            margin-right: 6px;
        }

        .message-bubble.outgoing::before {
            content: "";
            position: absolute;
            top: 0;
            right: -8px;
            width: 0;
            height: 0;
            border-top: 0px solid transparent;
            border-bottom: 10px solid transparent;
            border-left: 8px solid var(--wa-green-bubble);
        }

        /* Incoming message style */
        .message-bubble.incoming {
            background-color: var(--wa-white-bubble);
            color: var(--wa-text-primary);
            border-top-left-radius: 0px;
            margin-left: 6px;
        }

        .message-bubble.incoming::before {
            content: "";
            position: absolute;
            top: 0;
            left: -8px;
            width: 0;
            height: 0;
            border-top: 0px solid transparent;
            border-bottom: 10px solid transparent;
            border-right: 8px solid var(--wa-white-bubble);
        }

        /* Content spacing */
        .message-text {
            font-size: 16px; /* Increased to 16px for reading layout scaling */
            padding-right: 28px;
            white-space: pre-wrap;
            margin-bottom: 2px;
        }

        /* Timestamp bottom-right */
        .message-meta {
            display: flex;
            align-items: center;
            justify-content: flex-end;
            align-self: flex-end;
            margin-left: auto;
            margin-top: -3px;
            gap: 3px;
        }

        .message-time {
            font-size: 10.5px;
            color: var(--wa-text-meta);
            user-select: none;
        }

        .message-status {
            display: flex;
            align-items: center;
        }

        .status-svg {
            width: 15px;
            height: 15px;
            fill: #8696a0;
        }



        /* System Messages */
        .system-message-row {
            display: flex;
            justify-content: center;
            width: 100%;
            margin: 12px 0 6px 0;
        }

        .system-bubble {
            background-color: rgba(255, 255, 255, 0.88);
            color: #54656f;
            font-size: 11.5px;
            padding: 6px 14px;
            border-radius: 7px;
            box-shadow: 0 1px 1px rgba(0,0,0,0.06);
            display: flex;
            align-items: center;
            text-transform: uppercase;
            letter-spacing: 0.6px;
            font-weight: 600;
            gap: 5px;
        }

        /* Typing indicator bubble */
        .typing-bubble {
            align-self: flex-start;
            background-color: var(--wa-white-bubble);
            border-radius: 8.5px;
            border-top-left-radius: 0px;
            margin-left: 6px;
            padding: 12px 18px;
            display: none;
            align-items: center;
            gap: 4px;
            box-shadow: 0 1px 0.5px rgba(0,0,0,0.13);
            margin-bottom: 3px;
        }

        .typing-bubble.active {
            display: flex;
        }

        .typing-bubble::before {
            content: "";
            position: absolute;
            top: 0;
            left: -8px;
            width: 0;
            height: 0;
            border-top: 0px solid transparent;
            border-bottom: 10px solid transparent;
            border-right: 8px solid var(--wa-white-bubble);
        }

        .dot-pulse {
            width: 7px;
            height: 7px;
            background-color: #8696a0;
            border-radius: 50%;
            display: inline-block;
            animation: dotPulse 1.2s infinite ease-in-out;
        }

        .dot-pulse:nth-child(2) {
            animation-delay: 0.2s;
        }

        .dot-pulse:nth-child(3) {
            animation-delay: 0.4s;
        }

        @keyframes dotPulse {
            0%, 100% {
                transform: scale(0.6);
                opacity: 0.4;
            }
            50% {
                transform: scale(1.1);
                opacity: 1;
            }
        }

        /* --- FOOTER INPUT STYLES --- */
        .chat-footer {
            height: 60px;
            background-color: var(--wa-footer-bg);
            border-top: 1.5px solid var(--wa-border-color);
            display: flex;
            align-items: center;
            padding: 0 16px;
            gap: 12px;
            z-index: 10;
            transition: all 0.3s cubic-bezier(0.1, 0.8, 0.3, 1);
        }

        .chat-footer.disabled {
            background-color: #e9ecef;
        }

        .footer-action-btn {
            background: none;
            border: none;
            color: #54656f;
            cursor: pointer;
            width: 40px;
            height: 40px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 50%;
            transition: background-color 0.2s ease, color 0.2s ease;
        }

        .footer-action-btn:hover {
            background-color: rgba(0,0,0,0.06);
            color: var(--wa-text-primary);
        }

        .footer-action-btn svg {
            width: 24px;
            height: 24px;
            fill: currentColor;
        }

        .input-bar-container {
            flex: 1;
            position: relative;
            display: flex;
            align-items: center;
        }

        .message-input {
            width: 100%;
            height: 46px; /* Increased from 42px for readable scaling */
            background-color: #ffffff;
            border: none;
            border-radius: 23px; /* Adjusted to 23px for perfectly rounded edges */
            padding: 0 18px;
            font-size: 16.5px; /* Increased from 15px for readable text typed size */
            outline: none;
            color: var(--wa-text-primary);
            font-family: inherit;
            box-shadow: 0 1px 1.5px rgba(0,0,0,0.06);
            transition: all 0.2s ease;
        }

        .message-input:focus {
            box-shadow: 0 1px 3px rgba(0,0,0,0.12);
        }

        .message-input:disabled {
            background-color: #e1e4e6;
            color: var(--wa-text-meta);
            cursor: not-allowed;
            box-shadow: none;
        }

        .send-button-container {
            display: flex;
            align-items: center;
            justify-content: center;
            width: 42px;
            height: 42px;
            position: relative;
        }

        .circular-btn {
            width: 42px;
            height: 42px;
            border-radius: 50%;
            background-color: var(--wa-green-send);
            border: none;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #ffffff;
            cursor: pointer;
            box-shadow: 0 1.5px 3px rgba(0,0,0,0.16);
            transition: all 0.25s cubic-bezier(0.1, 0.8, 0.3, 1);
        }

        .circular-btn:hover {
            background-color: #008f72;
            transform: scale(1.05);
        }

        .circular-btn:active {
            transform: scale(0.95);
        }

        .circular-btn:disabled {
            background-color: #a0dbcf;
            cursor: not-allowed;
            transform: none;
            box-shadow: none;
        }

        .circular-btn svg {
            width: 20px;
            height: 20px;
            fill: currentColor;
        }

        .circular-btn.mic-mode {
            background-color: transparent;
            color: #54656f;
            box-shadow: none;
        }

        .circular-btn.mic-mode:hover {
            background-color: rgba(0,0,0,0.06);
            color: var(--wa-text-primary);
        }

        /* Toast notifications */
        .toast {
            position: absolute;
            bottom: 80px;
            left: 50%;
            transform: translateX(-50%) translateY(10px);
            background-color: #323232;
            color: #ffffff;
            padding: 8px 18px;
            border-radius: 4px;
            font-size: 13.5px;
            z-index: 1000;
            box-shadow: 0 3px 10px rgba(0,0,0,0.2);
            opacity: 0;
            pointer-events: none;
            transition: all 0.25s cubic-bezier(0.1, 0.8, 0.3, 1);
        }

        .toast.show {
            opacity: 1;
            transform: translateX(-50%) translateY(0);
        }

        /* Profile Picture Preview Modal (WhatsApp Style) */
        .avatar-modal {
    display: none !important; /* Controlled purely by JS now */
    position: fixed !important;
    z-index: 99999 !important; /* Keeps it above absolutely everything */
    left: 0;
    top: 0;
    width: 100vw;
    height: 100vh;
    background-color: rgba(11, 20, 26, 0.9) !important;
    backdrop-filter: blur(8px);
    align-items: center;
    justify-content: center;
}

        .avatar-modal.show {
            opacity: 1;
            visibility: visible;     /* Instantly animate visible */
            pointer-events: auto;    /* Enable all target clicks and close actions */
        }

        .avatar-modal-content {
            position: relative;
            background-color: #ffffff;
            border-radius: 12px;
            overflow: hidden;
            width: 320px;
            box-shadow: 0 12px 36px rgba(0, 0, 0, 0.4);
            transform: scale(0.9);
            transition: transform 0.25s cubic-bezier(0.1, 0.8, 0.3, 1);
            display: flex;
            flex-direction: column;
            align-items: center;
        }

        .avatar-modal.show .avatar-modal-content {
            transform: scale(1);
        }

        .avatar-modal-close {
            position: absolute;
            top: 8px;
            right: 14px;
            color: #54656f;
            font-size: 28px;
            font-weight: bold;
            cursor: pointer;
            z-index: 10;
            transition: color 0.2s ease;
        }

        .avatar-modal-close:hover {
            color: #111b21;
        }

        .avatar-modal-img-container {
            width: 320px;
            height: 320px;
            position: relative;
            background-color: #54656f; /* Muted WhatsApp gray fallback */
            display: flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;
        }

        .modal-default-avatar-icon {
            position: absolute;
            color: #ffffff;
            opacity: 0.65;
            display: flex;
            align-items: center;
            justify-content: center;
            width: 100%;
            height: 100%;
        }

        .avatar-modal-img {
    position: absolute;
    top: 0;
    left: 0;
    width: 100%;
    height: 100%;
    object-fit: cover;
    opacity: 1 !important; /* Brute-force override to prevent invisible loading bugs */
    z-index: 2;
}

        .avatar-modal-title {
            width: 100%;
            padding: 14px 20px;
            font-size: 17px;
            font-weight: 600;
            color: #111b21;
            background-color: #ffffff;
            text-align: left;
            border-top: 1px solid #f0f2f5;
        }
    </style>
</head>
<body>
    <!-- Hidden background audio loop -->
    <audio id="bg-audio" loop>
        <source src="audio/bg_music.mp3" type="audio/mpeg">
    </audio>

    <div class="app-container">
        <!-- --- HEADER --- -->
        <header class="chat-header">
            <div class="header-left">
                <div class="avatar-container">
                    <div class="default-avatar-icon">
                        <svg viewBox="0 0 24 24" width="28" height="28" fill="currentColor"><path d="M12 12c2.21 0 4-1.79 4-4s-1.79-4-4-4-4 1.79-4 4 1.79 4 4 4zm0 2c-2.67 0-8 1.34-8 4v2h16v-2c0-2.66-5.33-4-8-4z"/></svg>
                    </div>
                    <img src="img/custom_dp.png" alt="Suchinta Avatar" class="avatar-img" onerror="this.style.opacity='0';" onload="this.style.opacity='1';">
                </div>
                <div class="profile-details">
                    <span class="contact-name">Suchinta</span>
                    <span class="contact-status" id="chat-status"></span>
                </div>
            </div>
            
            <div class="header-actions">
                <!-- Video Call -->
                <button class="header-btn" title="Video Call" disabled style="opacity: 0.45; cursor: default;">
                    <svg viewBox="0 0 24 24"><path d="M17 10.5V7c0-.55-.45-1-1-1H4c-.55 0-1 .45-1 1v10c0 .55.45 1 1 1h12c.55 0 1-.45 1-1v-3.5l4 4v-11l-4 4z"/></svg>
                </button>
                <!-- Voice Call -->
                <button class="header-btn" title="Voice Call" disabled style="opacity: 0.45; cursor: default;">
                    <svg viewBox="0 0 24 24"><path d="M20.01 15.38c-1.23 0-2.42-.2-3.53-.56a.977.977 0 0 0-1.01.24l-2.2 2.2a15.045 15.045 0 0 1-6.59-6.59l2.2-2.2c.28-.28.36-.67.25-1.02C8.79 6.33 8.6 5.14 8.6 3.91c0-.55-.45-1-1-1H3.99c-.56 0-1 .45-1 1C2.99 12.39 9.6 19 18 19.01c.56 0 1-.44 1-1v-2.63c0-.55-.45-1-1-1z"/></svg>
                </button>
                <!-- Background Music Toggle -->
                <button class="header-btn" id="audio-toggle-btn" title="Mute/Unmute Music">
                    <svg viewBox="0 0 24 24" id="audio-btn-icon"><path d="M3 9v6h4l5 5V4L7 9H3zm13.5 3c0-1.77-1.02-3.29-2.5-4.03v8.05c1.48-.73 2.5-2.25 2.5-4.02zM14 3.23v2.06c2.89.86 5 3.54 5 6.71s-2.11 5.85-5 6.71v2.06c4.01-.91 7-4.49 7-8.77s-2.99-7.86-7-8.77z"/></svg>
                </button>
                <!-- Search -->
                <button class="header-btn" title="Search Chat">
                    <svg viewBox="0 0 24 24"><path d="M15.9 14.3H15l-.3-.3c1-1.1 1.6-2.7 1.6-4.3 0-3.7-3-6.7-6.7-6.7S3 6 3 9.7s3 6.7 6.7 6.7c1.6 0 3.2-.6 4.3-1.6l.3.3v.9l5.1 5.1 1.5-1.5-5-5.1zm-6.2 0c-2.6 0-4.6-2.1-4.6-4.6s2.1-4.6 4.6-4.6 4.6 2.1 4.6 4.6-2 4.6-4.6 4.6z"/></svg>
                </button>
                <!-- Menu -->
                <button class="header-btn" id="menu-btn" title="Menu">
                    <svg viewBox="0 0 24 24"><path d="M12 8c1.1 0 2-.9 2-2s-.9-2-2-2-2 .9-2 2 .9 2 2 2zm0 2c-1.1 0-2 .9-2 2s.9 2 2 2 2-.9 2-2-.9-2-2-2zm0 6c-1.1 0-2 .9-2 2s.9 2 2 2 2-.9 2-2-.9-2-2-2z"/></svg>
                </button>
                
                <!-- Floating Menu Dropdown -->
                <div class="menu-dropdown" id="dropdown-menu">
                    <button class="dropdown-item" id="menu-clear">Clear Chat</button>
                    <button class="dropdown-item" id="menu-block">Simulate Block</button>
                    <button class="dropdown-item" id="menu-unblock">Simulate Unblock</button>
                </div>
            </div>
        </header>

        <!-- --- CHAT MESSAGES BODY --- -->
        <main class="chat-body" id="chat-body-container">
            <!-- Persistent Messages from Database -->
            <?php foreach ($historicalMessages as $msg): ?>
                <?php 
                $sender = $msg['sender'];
                $text = htmlspecialchars($msg['message_text']);
                $time = date('h:i A', strtotime($msg['timestamp'] ?? 'now'));
                ?>
                
                <?php if ($sender === 'system'): ?>
                    <div class="system-message-row">
                        <div class="system-bubble">
                            <svg viewBox="0 0 24 24" width="14" height="14" style="fill: currentColor; vertical-align: middle;"><path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm1 15h-2v-6h2v6zm0-8h-2V7h2v2z"/></svg>
                            <span><?php echo $text; ?></span>
                        </div>
                    </div>
                <?php elseif ($sender === 'user'): ?>
                    <div class="message-row row-outgoing">
                        <div class="message-bubble outgoing">
                            <div class="message-text"><?php echo $text; ?></div>
                            <div class="message-meta">
                                <span class="message-time"><?php echo $time; ?></span>
                                <span class="message-status">
                                    <svg class="status-svg" viewBox="0 0 24 24"><path d="M0 0h24v24H0z" fill="none"/><path d="M18 7l-1.41-1.41-6.34 6.34 1.41 1.41L18 7zm4.24-1.41L11.66 16.17 7.48 12l-1.41 1.41L11.66 19l12-12-1.42-1.41zM2 12l1.41-1.41 4.24 4.24-1.41 1.41L2 12z"/></svg>
                                </span>
                            </div>
                        </div>
                    </div>
                <?php else: // suchinta ?>
                    <div class="message-row row-incoming">
                        <div class="message-bubble incoming">
                            <div class="message-text"><?php echo $text; ?></div>
                            <div class="message-meta">
                                <span class="message-time"><?php echo $time; ?></span>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>
            <?php endforeach; ?>

            <!-- Typing indicator skeleton bubble -->
            <div class="message-row row-incoming">
                <div class="typing-bubble" id="typing-skeleton">
                    <span class="dot-pulse"></span>
                    <span class="dot-pulse"></span>
                    <span class="dot-pulse"></span>
                </div>
            </div>
        </main>

        <!-- --- INPUT FOOTER --- -->
        <footer class="chat-footer <?php echo $isBlocked ? 'disabled' : ''; ?>" id="footer-container">
            <!-- Smiley button -->
            <button class="footer-action-btn" title="Emojis" id="emoji-btn" <?php echo $isBlocked ? 'disabled' : ''; ?>>
                <svg viewBox="0 0 24 24"><path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm0 18c-4.41 0-8-3.59-8-8s3.59-8 8-8 8 3.59 8 8-3.59 8-8 8zm-3.5-9c.83 0 1.5-.67 1.5-1.5S9.33 8 8.5 8 7 8.67 7 9.5 7.67 11 8.5 11zm7 0c.83 0 1.5-.67 1.5-1.5S16.33 8 15.5 8s-1.5.67-1.5 1.5.67 1.5 1.5 1.5zm-7 4c1.22 1.63 3.16 2.5 5 2.5s3.78-.87 5-2.5H8.5z"/></svg>
            </button>
            <!-- Attachment button -->
            <button class="footer-action-btn" title="Attach file" id="attach-btn" <?php echo $isBlocked ? 'disabled' : ''; ?>>
                <svg viewBox="0 0 24 24"><path d="M2 12.5C2 9.46 4.46 7 7.5 7H18c2.21 0 4 1.79 4 4s-1.79 4-4 4H9.5c-1.38 0-2.5-1.12-2.5-2.5S8.12 10 9.5 10H17v1.5H9.5c-.55 0-1 .45-1 1s.45 1 1 1H18c1.38 0 2.5-1.12 2.5-2.5S19.38 8.5 18 8.5H7.5C5.29 8.5 3.5 10.29 3.5 12.5S5.29 16.5 7.5 16.5H16V18H7.5C4.46 18 2 15.54 2 12.5z"/></svg>
            </button>
            
            <div class="input-bar-container">
                <input 
                    type="text" 
                    class="message-input" 
                    id="message-input" 
                    placeholder="<?php echo $isBlocked ? 'You Cannot Reply to this conversation' : 'Type a message'; ?>" 
                    autocomplete="off"
                    <?php echo $isBlocked ? 'disabled' : ''; ?>
                >
            </div>
            
            <!-- Send Button -->
            <div class="send-button-container">
                <button 
                    class="circular-btn <?php echo !$isBlocked ? 'mic-mode' : ''; ?>" 
                    id="send-btn" 
                    title="Send"
                    <?php echo $isBlocked ? 'disabled' : ''; ?>
                >
                    <?php if ($isBlocked): ?>
                        <svg viewBox="0 0 24 24" id="btn-icon"><path d="M18 8h-1V6c0-2.76-2.24-5-5-5S7 3.24 7 6v2H6c-1.1 0-2 .9-2 2v10c0 1.1.9 2 2 2h12c1.1 0 2-.9 2-2V10c0-1.1-.9-2-2-2zm-6 9c-1.1 0-2-.9-2-2s.9-2 2-2 2 .9 2 2-.9 2-2 2zm3.1-9H8.9V6c0-1.71 1.39-3.1 3.1-3.1 1.71 0 3.1 1.39 3.1 3.1v2z"/></svg>
                    <?php else: ?>
                        <svg viewBox="0 0 24 24" id="btn-icon"><path d="M12 14c1.66 0 3-1.34 3-3V5c0-1.66-1.34-3-3-3S9 3.34 9 5v6c0 1.66 1.34 3 3 3zm5.3-3c0 3-2.54 5.1-5.3 5.1S6.7 14 6.7 11H5c0 3.41 2.72 6.23 6 6.72V21h2v-3.28c3.28-.48 6-3.3 6-6.72h-1.7z"/></svg>
                    <?php endif; ?>
                </button>
            </div>
        </footer>

        <!-- Toast element -->
        <div class="toast" id="toast-notify">Action completed</div>
    </div>

    <!-- --- JAVASCRIPT ENGINE --- -->
    <script>
        // DOM Elements
        const messageInput = document.getElementById('message-input');
        const sendBtn = document.getElementById('send-btn');
        const btnIcon = document.getElementById('btn-icon');
        const chatBody = document.getElementById('chat-body-container');
        const chatStatus = document.getElementById('chat-status');
        const footerContainer = document.getElementById('footer-container');
        const typingSkeleton = document.getElementById('typing-skeleton');
        
        // Menu Elements
        const menuBtn = document.getElementById('menu-btn');
        const dropdownMenu = document.getElementById('dropdown-menu');
        const menuClear = document.getElementById('menu-clear');
        const menuBlock = document.getElementById('menu-block');
        const menuUnblock = document.getElementById('menu-unblock');
        const toastNotify = document.getElementById('toast-notify');

        // Track Blocked state in JS
        let isBlockedState = <?php echo $isBlocked ? 'true' : 'false'; ?>;

        // SVG Constants
        const micSvg = `<path d="M12 14c1.66 0 3-1.34 3-3V5c0-1.66-1.34-3-3-3S9 3.34 9 5v6c0 1.66 1.34 3 3 3zm5.3-3c0 3-2.54 5.1-5.3 5.1S6.7 14 6.7 11H5c0 3.41 2.72 6.23 6 6.72V21h2v-3.28c3.28-.48 6-3.3 6-6.72h-1.7z"/>`;
        const planeSvg = `<path d="M2 21l21-9L2 3v7l15 2-15 2z"/>`;
        const lockSvg = `<path d="M18 8h-1V6c0-2.76-2.24-5-5-5S7 3.24 7 6v2H6c-1.1 0-2 .9-2 2v10c0 1.1.9 2 2 2h12c1.1 0 2-.9 2-2V10c0-1.1-.9-2-2-2zm-6 9c-1.1 0-2-.9-2-2s.9-2 2-2 2 .9 2 2-.9 2-2 2zm3.1-9H8.9V6c0-1.71 1.39-3.1 3.1-3.1 1.71 0 3.1 1.39 3.1 3.1v2z"/>`;

        // Checkmark SVGs
        const singleCheckSvg = `<svg class="status-svg" viewBox="0 0 24 24"><path d="M9 16.17L4.83 12l-1.42 1.41L9 19 21 7l-1.41-1.41z"/></svg>`;
        const doubleCheckSvg = `<svg class="status-svg" viewBox="0 0 24 24"><path d="M0 0h24v24H0z" fill="none"/><path d="M18 7l-1.41-1.41-6.34 6.34 1.41 1.41L18 7zm4.24-1.41L11.66 16.17 7.48 12l-1.41 1.41L11.66 19l12-12-1.42-1.41zM2 12l1.41-1.41 4.24 4.24-1.41 1.41L2 12z"/></svg>`;

        // Autoscroll to bottom
        function scrollToBottom() {
            chatBody.scrollTop = chatBody.scrollHeight;
        }

        // Run autoscroll on initial load
        window.addEventListener('DOMContentLoaded', () => {
            scrollToBottom();
            updateMenuStates();
        });

        // Toggle dropdown menu
        menuBtn.addEventListener('click', (e) => {
            e.stopPropagation();
            dropdownMenu.classList.toggle('show');
        });

        // Close dropdown when clicking outside
        document.addEventListener('click', () => {
            dropdownMenu.classList.remove('show');
        });

        // Show Toast Notification
        function showToast(message) {
            toastNotify.textContent = message;
            toastNotify.classList.add('show');
            setTimeout(() => {
                toastNotify.classList.remove('show');
            }, 3000);
        }

        // Toggle state styling of send button based on input text
        messageInput.addEventListener('input', () => {
            if (isBlockedState) return;
            const hasText = messageInput.value.trim().length > 0;
            if (hasText) {
                sendBtn.classList.remove('mic-mode');
                btnIcon.innerHTML = planeSvg;
                btnIcon.style.transform = 'rotate(45deg)';
                btnIcon.style.marginLeft = '2px';
            } else {
                sendBtn.classList.add('mic-mode');
                btnIcon.innerHTML = micSvg;
                btnIcon.style.transform = 'none';
                btnIcon.style.marginLeft = '0';
            }
        });

        // Helper to format time
        function getFormattedTime() {
            const date = new Date();
            let hours = date.getHours();
            let minutes = date.getMinutes();
            const ampm = hours >= 12 ? 'PM' : 'AM';
            hours = hours % 12;
            hours = hours ? hours : 12; // hour 0 = 12
            minutes = minutes < 10 ? '0' + minutes : minutes;
            return `${hours}:${minutes} ${ampm}`;
        }

        // Enable / Disable Input controls
        function setBlockUIState(blocked) {
            isBlockedState = blocked;
            if (blocked) {
                messageInput.disabled = true;
                messageInput.placeholder = 'You Cannot Reply to this conversation';
                messageInput.value = '';
                sendBtn.disabled = true;
                sendBtn.className = 'circular-btn'; // remove mic-mode
                btnIcon.innerHTML = lockSvg;
                btnIcon.style.transform = 'none';
                btnIcon.style.marginLeft = '0';
                footerContainer.classList.add('disabled');
                document.getElementById('emoji-btn').disabled = true;
                document.getElementById('attach-btn').disabled = true;
            } else {
                messageInput.disabled = false;
                messageInput.placeholder = 'Type a message';
                sendBtn.disabled = false;
                sendBtn.className = 'circular-btn mic-mode';
                btnIcon.innerHTML = micSvg;
                btnIcon.style.transform = 'none';
                btnIcon.style.marginLeft = '0';
                footerContainer.classList.remove('disabled');
                document.getElementById('emoji-btn').disabled = false;
                document.getElementById('attach-btn').disabled = false;
            }
            updateMenuStates();
        }

        function updateMenuStates() {
            if (isBlockedState) {
                menuBlock.style.display = 'none';
                menuUnblock.style.display = 'block';
            } else {
                menuBlock.style.display = 'block';
                menuUnblock.style.display = 'none';
            }
        }

        // Append Message Node Dynamically
        function appendMessage(text, sender, customTime = null) {
            const timeStr = customTime || getFormattedTime();
            const row = document.createElement('div');
            row.className = `message-row row-${sender}`;

            if (sender === 'outgoing') {
                row.innerHTML = `
                    <div class="message-bubble outgoing">
                        <div class="message-text">${escapeHTML(text)}</div>
                        <div class="message-meta">
                            <span class="message-time">${timeStr}</span>
                            <span class="message-status" id="status-${Date.now()}">
                                ${singleCheckSvg}
                            </span>
                        </div>
                    </div>
                `;
            } else {
                row.innerHTML = `
                    <div class="message-bubble incoming">
                        <div class="message-text">${escapeHTML(text)}</div>
                        <div class="message-meta">
                            <span class="message-time">${timeStr}</span>
                        </div>
                    </div>
                `;
            }

            chatBody.insertBefore(row, typingSkeleton.parentNode);
            scrollToBottom();
            
            return row.querySelector('.message-status');
        }

        // HTML escaping
        function escapeHTML(str) {
            return str
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#039;');
        }

        // System Message Appending
        function appendSystemMessage(text) {
            const row = document.createElement('div');
            row.className = 'system-message-row';
            row.innerHTML = `
                <div class="system-bubble">
                    <svg viewBox="0 0 24 24" width="14" height="14" style="fill: currentColor; vertical-align: middle;"><path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm1 15h-2v-6h2v6zm0-8h-2V7h2v2z"/></svg>
                    <span>${escapeHTML(text)}</span>
                </div>
            `;
            chatBody.insertBefore(row, typingSkeleton.parentNode);
            scrollToBottom();
        }

        // Send message flow
        async function sendMessage() {
            if (isBlockedState) return;
            const text = messageInput.value.trim();
            if (!text) return;

            // 1. Instantly append user message with single tick
            const statusContainer = appendMessage(text, 'outgoing');
            
            // Clear input box
            messageInput.value = '';
            // Reset button to mic
            sendBtn.classList.add('mic-mode');
            btnIcon.innerHTML = micSvg;
            btnIcon.style.transform = 'none';
            btnIcon.style.marginLeft = '0';

            try {
                // 2. Post to backend
                const response = await fetch('backend.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json'
                    },
                    body: JSON.stringify({ message: text })
                });

                if (!response.ok) {
                    throw new Error('Network error occurred.');
                }

                const data = await response.json();
                
                // 3. Update outgoing checkmark to double checkmark (solid gray delivered permanent ✓✓)
                if (statusContainer) {
                    statusContainer.innerHTML = doubleCheckSvg;
                }

                // 4. State evaluation of reply
                if (data.reply) {
                    // Show typing indicator bubble inside chat window and 'typing...' in header
                    chatStatus.innerHTML = 'typing...';
                    chatStatus.classList.add('typing');
                    typingSkeleton.classList.add('active');
                    scrollToBottom();

                    // Hold state for exactly 2 seconds (2000ms)
                    setTimeout(() => {
                        // Remove indicators
                        typingSkeleton.classList.remove('active');
                        chatStatus.innerHTML = '';
                        chatStatus.classList.remove('typing');

                        // Append reply
                        appendMessage(data.reply, 'incoming');

                        // Handle block if applicable
                        if (data.blocked) {
                            setBlockUIState(true);
                            appendSystemMessage('This conversation is locked. You cannot reply.');
                        }
                    }, 2000);
                } else {
                    // No reply: no typing animation shown. Just assess block state
                    if (data.blocked) {
                        setBlockUIState(true);
                        appendSystemMessage('This conversation is locked. You cannot reply.');
                    }
                }

            } catch (err) {
                console.error(err);
                typingSkeleton.classList.remove('active');
                chatStatus.innerHTML = '';
                chatStatus.classList.remove('typing');
                appendSystemMessage('Message failed to send. Check your connection.');
            }
        }

        // Input button handlers
        sendBtn.addEventListener('click', sendMessage);
        messageInput.addEventListener('keydown', (e) => {
            if (e.key === 'Enter') {
                sendMessage();
            }
        });

        // Header Menu Operations
        menuClear.addEventListener('click', async () => {
            try {
                const response = await fetch('backend.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ message: 'clear' })
                });
                
                if (response.ok) {
                    // Remove all chat items except typing indicator
                    const rows = chatBody.querySelectorAll('.message-row, .system-message-row');
                    rows.forEach(row => {
                        if (!row.contains(typingSkeleton)) {
                            row.remove();
                        }
                    });
                    showToast('Chat history cleared.');
                }
            } catch(err) {
                console.error(err);
                showToast('Failed to clear database logs.');
            }
        });

        menuBlock.addEventListener('click', async () => {
            if (isBlockedState) return;
            try {
                const response = await fetch('backend.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ message: 'block' })
                });
                const data = await response.json();
                
                setBlockUIState(true);
                if (data.reply) {
                    appendMessage(data.reply, 'incoming');
                }
                appendSystemMessage('This conversation is locked.');
                showToast('Contact blocked.');
            } catch (err) {
                console.error(err);
            }
        });

        menuUnblock.addEventListener('click', async () => {
            if (!isBlockedState) return;
            try {
                const response = await fetch('backend.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ message: 'unblock' })
                });
                const data = await response.json();
                
                setBlockUIState(false);
                if (data.reply) {
                    appendMessage(data.reply, 'incoming');
                }
                appendSystemMessage('Conversation has been unlocked.');
                showToast('Contact unblocked.');
            } catch (err) {
                console.error(err);
            }
        });

        // --- Background Audio Feature ---
        const bgAudio = document.getElementById('bg-audio');
        const audioToggleBtn = document.getElementById('audio-toggle-btn');
        const audioBtnIcon = document.getElementById('audio-btn-icon');
        
        let audioInitialized = false;

        const playingSvg = `<path d="M3 9v6h4l5 5V4L7 9H3zm13.5 3c0-1.77-1.02-3.29-2.5-4.03v8.05c1.48-.73 2.5-2.25 2.5-4.02zM14 3.23v2.06c2.89.86 5 3.54 5 6.71s-2.11 5.85-5 6.71v2.06c4.01-.91 7-4.49 7-8.77s-2.99-7.86-7-8.77z"/>`;
        const mutedSvg = `<path d="M16.5 12c0-1.77-1.02-3.29-2.5-4.03v2.21l2.45 2.45c.03-.21.05-.42.05-.63zm2.5 0c0 .94-.2 1.82-.54 2.64l1.51 1.51C20.63 14.91 21 13.5 21 12c0-4.28-2.99-7.86-7-8.77v2.06c2.89.86 5 3.54 5 6.71zM4.27 3L3 4.27 7.73 9H3v6h4l5 5v-6.73l4.25 4.25c-.67.52-1.42.93-2.25 1.18v2.06c1.38-.31 2.63-.95 3.69-1.81L19.73 21 21 19.73l-9-9L4.27 3zM12 4L9.91 6.09 12 8.18V4z"/>`;

        // 1. Typing trigger: play music upon typing the first character exactly once
        messageInput.addEventListener('input', () => {
            if (!audioInitialized && messageInput.value.length > 0) {
                audioInitialized = true;
                bgAudio.play().then(() => {
                    audioBtnIcon.innerHTML = playingSvg;
                }).catch(err => {
                    console.log('Autoplay restriction or missing file: ' + err.message);
                });
            }
        });

        // 2. Manual toggle click
        audioToggleBtn.addEventListener('click', () => {
            if (bgAudio.paused) {
                bgAudio.play().then(() => {
                    audioBtnIcon.innerHTML = playingSvg;
                }).catch(err => {
                    console.log('Playback failed: ' + err.message);
                });
            } else {
                bgAudio.pause();
                audioBtnIcon.innerHTML = mutedSvg;
            }
            audioInitialized = true;
        });

       // --- FORCE OVERRIDE AVATAR MODAL ENGINE ---
const avatarTrigger = document.querySelector('.avatar-container');
const avatarModal = document.getElementById('avatar-modal');
const avatarClose = document.getElementById('avatar-modal-close');
const modalImg = document.getElementById('avatar-modal-img');

if (avatarTrigger && avatarModal) {
    avatarTrigger.addEventListener('click', (e) => {
        e.stopPropagation(); // Stop any parent container refresh/reload triggers
        avatarModal.style.setProperty('display', 'flex', 'important'); // Force block rendering
        if (modalImg) {
            modalImg.style.setProperty('opacity', '1', 'important'); // Pull image into sight
        }
    });
}

if (avatarClose && avatarModal) {
    avatarClose.addEventListener('click', (e) => {
        e.stopPropagation();
        avatarModal.style.setProperty('display', 'none', 'important'); // Drop frame completely
    });
}

// Close cleanly if user clicks the dark backdrop blur area
if (avatarModal) {
    avatarModal.addEventListener('click', (e) => {
        if (e.target === avatarModal) {
            avatarModal.style.setProperty('display', 'none', 'important');
        }
    });
}

        // Clicking the name/status text reloads the page
        if (profileDetails) {
            profileDetails.addEventListener('click', () => {
                window.location.reload();
            });
        }

        if (avatarClose && avatarModal) {
            avatarClose.addEventListener('click', (e) => {
                e.stopPropagation();
                avatarModal.classList.remove('show');
            });
        }

        if (avatarModal) {
            avatarModal.addEventListener('click', (e) => {
                if (e.target === avatarModal) {
                    avatarModal.classList.remove('show');
                }
            });
        }
    </script>

    <!-- Profile Picture Preview Modal -->
    <div id="avatar-modal" class="avatar-modal">
        <div class="avatar-modal-content">
            <span class="avatar-modal-close" id="avatar-modal-close">&times;</span>
            <div class="avatar-modal-img-container">
                <div class="modal-default-avatar-icon">
                    <svg viewBox="0 0 24 24" width="120" height="120" fill="currentColor"><path d="M12 12c2.21 0 4-1.79 4-4s-1.79-4-4-4-4 1.79-4 4 1.79 4 4 4zm0 2c-2.67 0-8 1.34-8 4v2h16v-2c0-2.66-5.33-4-8-4z"/></svg>
                </div>
                <img id="avatar-modal-img" src="img/custom_dp.png" alt="Large Avatar View" class="avatar-modal-img" onerror="this.style.opacity='0';" onload="this.style.opacity='1';">
            </div>
            <div class="avatar-modal-title">Suchinta</div>
        </div>
    </div>
</body>
</html>
