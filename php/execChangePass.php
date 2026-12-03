<?php
header("Access-Control-Allow-Origin: https://geocam.app");
header("Access-Control-Allow-Credentials: true");

require_once __DIR__ . "/passwordHelpers.php";


function shutdown()
{
    global $weOpened, $statusFile;
    if ($weOpened) file_put_contents($statusFile, "CLOSED");
}

$weOpened = false;

register_shutdown_function('shutdown');

if(isset($_POST["session"]) and file_exists("sessions.json") and isset($_POST["pass"]) and isset($_POST["passNew"]) and strlen($_POST["passNew"])) { 
    
    $statusFile = "status.txt";
    
    $dataStatus = file_get_contents($statusFile);
    
    $lockWaitStart = time();
    while ($dataStatus == "OPEN") {
        // The holder died without releasing: normal hold time is
        // milliseconds, so treat a lock this old as stale and proceed.
        if (time() - $lockWaitStart >= 10) break;
        sleep(1);
        $dataStatus = file_get_contents($statusFile);
    }
        
    file_put_contents($statusFile, "OPEN");
    
    try {
    
    $weOpened = true;
    
    $session = $_POST["session"];
    
    $sessions = json_decode(file_get_contents("sessions.json"));
    
    $sessionHash = hash("sha256", $session, false);
    
    $validSession = false;
    
    $newPass = hashPassword($_POST["passNew"]);
    
    for ($r=0; $r < count($sessions); $r++) {
        if ($sessionHash == $sessions[$r]->key && (time() - intval($sessions[$r]->time)) < 7776000) {
            $uID = $sessions[$r]->userId;
            $validSession = true;
        }
    }
    
    if ($validSession) {
        $users = json_decode(file_get_contents("users.json"));
        
        $response = "badPass";
        
        for ($i=0; $i < count($users); $i++) {
            
            //error_log("user id: " . $users[$i]->id);
            //error_log("uID: " . $uID);
            //error_log("pass: " . $users[$i]->pass);
            //error_log("old pass: " . $oldPass);
            
            
            if ($users[$i]->id == $uID and verifyPassword($_POST["pass"], $users[$i]->pass)) {
                
                $users[$i]->pass = $newPass;
                
                $time = strval(round(microtime(true)));
                $sessionNew = bin2hex(random_bytes(32));
                
                $keptSessions = [];
                for ($r=0; $r < count($sessions); $r++) {
                    if ($sessions[$r]->userId != $uID) array_push($keptSessions, $sessions[$r]);
                }
                $sessions = $keptSessions;
                
                $newSet = Array (
                    "key" => hash("sha256", $sessionNew, false),
                    "userId" => $uID,
                    "time" => $time,
                );
                array_push($sessions, $newSet);
                
                if (file_put_contents("users.json", json_encode($users)) && file_put_contents("sessions.json", json_encode($sessions))) {
                    $response = $sessionNew;
                    sendMessage("Look at that! " . $users[$i]->user . " changed their password");
                    logAction($users[$i]->user . " (user id " . $uID . ") changed their password");
                }
                
            }
        }
    
    } else {
        $response = "badSession";
    }    
        
    } catch (Throwable $e) {
       //echo 'And my error is: ' . $e->getMessage();
       file_put_contents($statusFile, "CLOSED");
    }
    
    file_put_contents($statusFile, "CLOSED");

} else {
    $response = ""; //bad post";
}

echo $response;

function sendMessage($msg) {
if (!file_exists("discord.txt")) return;

$webhookurl = trim(file_get_contents("discord.txt"));

if ($webhookurl === "") return;
$timestamp = date("c", strtotime("now"));
$json_data = json_encode([
    "content" => $msg,
    "tts" => false,
], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
$ch = curl_init( $webhookurl );

if ($ch === false) return;
curl_setopt( $ch, CURLOPT_HTTPHEADER, array('Content-type: application/json'));
curl_setopt( $ch, CURLOPT_POST, 1);
curl_setopt( $ch, CURLOPT_POSTFIELDS, $json_data);
curl_setopt( $ch, CURLOPT_FOLLOWLOCATION, 1);
curl_setopt( $ch, CURLOPT_HEADER, 0);
curl_setopt( $ch, CURLOPT_RETURNTRANSFER, 1);

// A dead webhook must not pin a PHP worker (and the response).
curl_setopt( $ch, CURLOPT_CONNECTTIMEOUT, 3);
curl_setopt( $ch, CURLOPT_TIMEOUT, 5);
curl_setopt( $ch, CURLOPT_NOSIGNAL, 1);

$response = curl_exec( $ch );
curl_close( $ch );
}

function logAction($msgLog) {
    $timeLog = strval(round(microtime(true)));
    
    $dateLog = gmdate("Y-m-d", $timeLog);
    
    $logFile = "../logs/log" . $dateLog . ".txt";
    
    $statusFileLog = "../logs/logStatus.txt";
    
    $dataStatusLog = file_get_contents($statusFileLog);
    
    $lockWaitStartLog = time();
    while ($dataStatusLog == "OPEN") {
        // A stale log lock must not stall a write while status.txt is held.
        if (time() - $lockWaitStartLog >= 10) break;
        sleep(1);
        $dataStatusLog = file_get_contents($statusFileLog);
    }
    
    file_put_contents($statusFileLog, "OPEN");
    
    if (file_exists($logFile)) {
        $logContents = file_get_contents($logFile);
        $logContents = $logContents . "\n" . $timeLog . " " . $msgLog;
    }  else {
        $logContents = $timeLog . " " . $msgLog;
    }
    
    file_put_contents($logFile, $logContents);    
    chmod($logFile, 0640);
    file_put_contents($statusFileLog, "CLOSED");
}

?>