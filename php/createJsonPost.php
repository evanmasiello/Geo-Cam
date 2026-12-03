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


// check if file is able to be written to
// if yes then set no and proceed
// if not wait

// PHP discards the entire POST body when post_max_size is exceeded, so the
// field check below never sees the image. Answer instead of returning an
// empty 200 that the client can only report as a generic failure.
if (empty($_POST) && empty($_FILES) && !empty($_SERVER["CONTENT_LENGTH"])) {
    echo "tooBig";
    exit;
}

$hasFileUpload = isset($_FILES["image"]) && isset($_FILES["image"]["error"]) && $_FILES["image"]["error"] !== UPLOAD_ERR_NO_FILE;

if(($hasFileUpload or isset($_POST["image"])) and isset($_POST["lat"]) and isset($_POST["long"]) and isset($_POST["session"])) {
    
    // Validate the upload before touching the lock. An oversized or
    // undecodable payload must fail fast instead of stalling every writer
    // behind status.txt and leaving a junk image file behind.
    if ($hasFileUpload) {
        // The browser sends the image as a file part. The host's ModSecurity
        // rule set answers 406 to a high-entropy base64 data URL carried in a
        // normal POST field, so that shape must not be used.
        if ($_FILES["image"]["error"] === UPLOAD_ERR_INI_SIZE || $_FILES["image"]["error"] === UPLOAD_ERR_FORM_SIZE) {
            echo "tooBig";
            exit;
        }
        
        if ($_FILES["image"]["error"] !== UPLOAD_ERR_OK) {
            echo "badImage";
            exit;
        }
        
        if ($_FILES["image"]["size"] > 16000000) {
            echo "tooBig";
            exit;
        }
        
        $fileData = file_get_contents($_FILES["image"]["tmp_name"]);
        
        if ($fileData === false || $fileData === "") {
            echo "badImage";
            exit;
        }
    } else {
        // Legacy path: base64 data URL in a POST field, kept for older clients.
        $img = $_POST["image"];
        
        // ~12 MB of base64-inflated data. Legacy clients send a full 1080x1080
        // PNG, so this leaves ample headroom while refusing disk-fill uploads.
        if (strlen($img) > 16000000) {
            echo "tooBig";
            exit;
        }
        
        $img = str_replace(['data:image/png;base64,', 'data:image/jpeg;base64,'], '', $img);
        $img = str_replace(' ', '+', $img);
        
        $fileData = base64_decode($img, true);
        
        if ($fileData === false || $fileData === "") {
            echo "badImage";
            exit;
        }
    }

    $imageInfo = @getimagesizefromstring($fileData);

    // Accept PNG (legacy clients) or JPEG, and cap the dimensions so a
    // decompression bomb cannot exhaust memory when the thumbnail is generated.
    $imageType = is_array($imageInfo) ? ($imageInfo[2] ?? 0) : 0;
    if ($imageInfo === false || ($imageType !== IMAGETYPE_PNG && $imageType !== IMAGETYPE_JPEG) || $imageInfo[0] > 2160 || $imageInfo[1] > 2160) {
        echo "badImage";
        exit;
    }

    if (!is_numeric($_POST["lat"]) || !is_numeric($_POST["long"])) {
        echo "badRequest";
        exit;
    }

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
    
    $weOpened = true;
    
    file_put_contents($statusFile, "OPEN");
    
    try {
    
    $response = "badSession";

    $session = $_POST["session"];
    
    $sessions = json_decode(file_get_contents("sessions.json"));
    
    $sessionHash = hash("sha256", $session, false);
    
    $validSession = false;
    
    $uID = null;
    $userIDgood = null;

    for ($r=0; $r < count($sessions); $r++) {
        if ($sessionHash == $sessions[$r]->key && (time() - intval($sessions[$r]->time)) < 7776000) {
            $uID = $sessions[$r]->userId;
            
            $users = json_decode(file_get_contents("users.json"));
    
            for ($m=0; $m < count($users); $m++) {
                if ($users[$m]->id == $uID) {
                    if ($users[$m]->emailIsVerified) {
                        $validSession = true;
                    
                        $userIDgood = $m;
                    } else {
                        $response = "emailNotConfirmed";
                    }
                }
            }
            
        }
    }
    
    if ($userIDgood === null or $uID === null) {
        $validSession = false;
    }
    
    if (isset($_POST["vis"])) {
        if ($_POST["vis"] == "following") {
            $postVis = "following";
        } elseif ($_POST["vis"] == "all-local") {
            $postVis = "all-local";
        } else {
            $postVis = "all";
        }
    } else {
        $postVis = "all";
    }
    
    if ($validSession) {
    
       // file name
       $latPost = $_POST['lat'];
       $longPost = $_POST['long'];
       
       $jsonData = file_get_contents("../posts/posts.json");
    
       $jsonArray = json_decode($jsonData);
       
       $posts = is_array($jsonArray) ? $jsonArray : array();
       
       $id = 1;
       
       if (count($posts) > 0) {
           $id = $posts[count($posts)-1]->id + 1;
       }

       $imageExtension = ($imageType === IMAGETYPE_JPEG) ? 'jpg' : 'png';
       $filename = 'post' .$id .'.' .$imageExtension;
       
       //Add function to use binary search for post Id and image file name
       
       $location = '../posts/'.$filename;
       
       if (file_put_contents($location, $fileData) !== strlen($fileData)) {
           throw new RuntimeException("could not write " . $location);
       }

       // The thumbnail is generated after the lock is released (below): GD
       // re-encoding is the slowest part of an upload and must not block
       // every other writer.
       
    //   chmod($location, 0640);
       
       $filenameJson = "../posts/posts.json";
    
        $time = strval(round(microtime(true)));
        
        $likes = 0;
        
        // if ($time >= 1675486800 && $time < 1675573200) {
        //     $likes = 365;
        // }
    
        $newPost = Array (
            "id" => $id,
            "image" => $filename,
            "lat" => $latPost,
            "long" => $longPost,
            "time" => $time,
            "likes" => $likes,
            "user" => $uID,
            "visibility" => $postVis,
        );

        array_push($posts, $newPost);
    
        // encode array to json
        $json = json_encode($posts);

        if ($json === false || file_put_contents($filenameJson, $json) === false) {
            @unlink($location);
            throw new RuntimeException("could not write " . $filenameJson);
        }
        
        $users[$userIDgood]->postCount++;
       
        if (file_put_contents("users.json", json_encode($users)) === false) {
            // The post itself is saved; a failed counter update must not
            // report the whole upload as failed.
            error_log("createJsonPost: could not update users.json postCount");
        }
       
       $response = 1;
    
    }
    
    echo $response;
    
// change status file so that data is write able
   file_put_contents($statusFile, "CLOSED");
   $weOpened = false;
   
   // The post is already saved. Notification and logging are best-effort and
   // run after the lock is released so a slow webhook cannot delay uploads.
   if (isset($response) && $response === 1) {
       if (function_exists('fastcgi_finish_request')) {
           fastcgi_finish_request();
       }
       
       // The feed only uses smallPost<id>.jpg as a background placeholder, so
       // a briefly missing thumbnail is harmless. GD is optional here: if it
       // is not installed the full PNG still serves the post.
       try {
           if (function_exists('imagecreatefromstring')) {
               $image = @imagecreatefromstring($fileData);
               if ($image !== false) {
                   imagejpeg($image, "../posts/smallPost$id.jpg", 15);
                   imagedestroy($image);
               }
           }
       } catch (Throwable $e) {
       }

       try {
           sendMessage("Epic! " . $users[$userIDgood]->user . " just made a post! Its the " . ordinal($users[$userIDgood]->postCount) . " post that they've made");
       } catch (Throwable $e) {
       }
       
       try {
           logAction($users[$userIDgood]->user . " (user id " . $users[$userIDgood]->id . ") made post #" . $id . ", it was the " . ordinal($users[$userIDgood]->postCount) . " post that they made");
       } catch (Throwable $e) {
       }
   }
   
   exit;
   
        
    } catch (Throwable $e) {
       // Never fail silently: an empty 200 is indistinguishable from a hang
       // on the client, and hides disk-full / GD / write errors completely.
       error_log("createJsonPost: " . $e->getMessage());
       file_put_contents($statusFile, "CLOSED");
       $weOpened = false;
       echo "uploadError";
    }
   
   exit;
} else {
   // The client always sends image/lat/long/session; a direct caller that
   // does not gets a real answer instead of an empty 200.
   echo "badRequest";
}

function binarySearch(Array $arr, $x)
{
	// check for empty array
	if (count($arr) === 0) return false;
	$low = 0;
	$high = count($arr) - 1;
	
	while ($low <= $high) {
		
		// compute middle index
		$mid = floor(($low + $high) / 2);

		// element found at mid
		if($arr[$mid]->id == $x) {
			return true;
		}

		if ($x < $arr[$mid]->id) {
			// search the left side of the array
			$high = $mid -1;
		}
		else {
			// search the right side of the array
			$low = $mid + 1;
		}
	}
	
	// If we reach here element x doesnt exist
	return false;
}

function ordinal($number) {
    $ends = array('th','st','nd','rd','th','th','th','th','th','th');
    if ((($number % 100) >= 11) && (($number%100) <= 13))
        return $number. 'th';
    else
        return $number. $ends[$number % 10];
}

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
// A dead webhook must not pin a PHP worker (and the upload response).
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
    
    try {
        if (file_exists($logFile)) {
            $logContents = file_get_contents($logFile);
            $logContents = $logContents . "\n" . $timeLog . " " . $msgLog;
        }  else {
            $logContents = $timeLog . " " . $msgLog;
        }
        
        file_put_contents($logFile, $logContents);    
        chmod($logFile, 0640);
    } finally {
        file_put_contents($statusFileLog, "CLOSED");
    }
}

?>