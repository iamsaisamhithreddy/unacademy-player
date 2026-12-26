<?php

// Database configuration
$servername = "localhost";        
$username   = "";     
$password   = "";    
$dbname     = ""; 

// Telegram Bot configuration


$botToken    = "bot_token"; // Replace with your bot token


// Create database connection
$conn = new mysqli($servername, $username, $password, $dbname);

// Check connection
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}
?>
