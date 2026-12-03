<?php
header("Access-Control-Allow-Origin: https://geocam.app");
header("Access-Control-Allow-Credentials: true");


function shutdown()
{
    global $weOpened, $statusFile;
    if ($weOpened) file_put_contents($statusFile, "CLOSED");
}

$weOpened = false;

register_shutdown_function('shutdown');

$response = 0;

if(isset($_POST["id"]) and isset($_POST["session"]) and file_exists("sessions.json")){
    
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
    
    for ($r=0; $r < count($sessions); $r++) {
        if ($sessionHash == $sessions[$r]->key && (time() - intval($sessions[$r]->time)) < 7776000) {
            $uID = $sessions[$r]->userId;
            
            $users = json_decode(file_get_contents("users.json"));
    
            for ($m=0; $m < count($users); $m++) {
                if ($users[$m]->id == $uID) {
                    if ($users[$m]->emailIsVerified) {
                        $userIDStore = $m;
                        
                        $userLikes = json_decode($users[$m]->likes);
                        
                        for ($i=0; $i < count($userLikes); $i++) {
                            if ($userLikes[$i] == $_POST["id"]) {
                                $validSession = true;
                                unset($userLikes[$i]);
                            }
                        }
                    } else {
                        $response = "emailNotConfirmed";
                    }
                } else {
                    //$response = 0;
                }
            }
            
        }
    }
    
    if ($validSession) {
    
        $id = $_POST["id"];
        $filename = "../posts/posts.json";
        $posts = json_decode(file_get_contents($filename));
        $posts = array_values($posts);
        $postFound = false;
        $postIndex = -1;
        $low = 0;
        $high = count($posts) - 1;
        while ($low <= $high && !$postFound) {
            $mid = floor(($low + $high) / 2);
            if ($posts[$mid]->id == $id) {
                $postFound = true;
                $postIndex = $mid;
            } else if ($id < $posts[$mid]->id) {
                $high = $mid - 1;
            } else {
                $low = $mid + 1;
            }
        }
        if ($postFound) {
            $posts[$postIndex]->likes = $posts[$postIndex]->likes - 1;
        }
        
        //if ($posts[$id]->likes < 0) $posts[$id]->likes = 0;
        
        $users[$userIDStore]->likes = json_encode(array_values($userLikes));
    
        $json = json_encode($posts);
        
        if (file_put_contents($filename, $json) and file_put_contents("users.json", json_encode($users))) {
            $response = 1;
            
            
            sendMessage("Woah! " . $users[$userIDStore]->user . " just unliked a post! They have now liked " . count(json_decode($users[$userIDStore]->likes)) . " posts");
            logAction($users[$userIDStore]->user . " (user " . $users[$userIDStore]->id . ") unliked post #" . $_POST["id"] . " They've now liked " . count(json_decode($users[$userIDStore]->likes)) . " posts");
        } else {
            $response = 0;
        }
    
    }    
        
    } catch (Throwable $e) {
       //echo 'And my error is: ' . $e->getMessage();
       file_put_contents($statusFile, "CLOSED");
    }
    
    file_put_contents($statusFile, "CLOSED");
    
} else {
    $response = 0;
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