<?php
header("Access-Control-Allow-Origin: https://geocam.app");
header("Access-Control-Allow-Credentials: true");
require_once __DIR__ . "/store.php";
require_once __DIR__ . "/notify.php";





$response = 0;

if(isset($_POST["id"]) and isset($_POST["comment"]) and isset($_POST["session"]) and Store::has('sessions')) {
    
    $session = $_POST["session"];
    
    $sessions = Store::all('sessions');
    
    $sessionHash = hash("sha256", $session, false);
    
    $validSession = false;
    
    
        
        
    
    try {
            
        $containsBlocked = false;
        
        $blockedWords = Store::all('blockedWords');
            
        $testUname = str_replace(' ', '', strtolower($_POST["comment"]));
        
        for ($v=0; $v < count($blockedWords); $v++) {
            if (str_contains($testUname,$blockedWords[$v])) $containsBlocked = true;
            #error_log("blockedWord = " . $blockedWords[$v]);
        }
        
        
        for ($r=0; $r < count($sessions); $r++) {
            if ($sessionHash == $sessions[$r]->key && (time() - intval($sessions[$r]->time)) < 7776000) {
                $uID = $sessions[$r]->userId;
                
                $users = Store::all('users');
        
                for ($m=0; $m < count($users); $m++) {
                    if ($users[$m]->id == $uID) {
                        if ($users[$m]->emailIsVerified) {
                            $validSession = true;   
                            $uName = $users[$m]->user;
                        } else {
                            $response = "emailNotConfirmed";
                        }
                    } else {
                        //$response = 0;
                    }
                }
                
            }
        }
        
        if (strlen(trim($_POST["comment"])) <= 0) {
            $validSession = false;
            $response = "noComment";
        }
        
        if (strlen(trim($_POST["comment"])) > 150) {
            $response = "tooLong";
            $validSession = false;
        }
        
        if ($containsBlocked) {
            $response = "containsBlocked";
            $validSession = false;
        }
        
        if ($validSession) {
        
            $id = $_POST["id"];
            $comment = htmlspecialchars(trim($_POST["comment"]));
            $filename = "../posts/posts.json";
            $posts = Store::all('posts');

            $posts = array_values($posts);

            $time = strval(round(microtime(true)));

            $postIndex = -1;
            $low = 0;
            $high = count($posts) - 1;
            $postFound = false;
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

            if (!$postFound) {
                $response = 0;
                $validSession = false;
            } else {
                if (isset($posts[$postIndex]->comments) && $posts[$postIndex]->comments != null) {
                    $commentsArr = json_decode($posts[$postIndex]->comments);
                    $newComment = Array (
                            "id" => $commentsArr[count($commentsArr) - 1]->id + 1,
                            "time" => $time,
                            "user" => $uID,
                            "comment" => $comment,
                        );
                    array_push($commentsArr,$newComment);
                } else {
                    $commentsArr = [];
                    $newComment = Array (
                            "id" => 0,
                            "time" => $time,
                            "user" => $uID,
                            "comment" => $comment,
                        );
                    array_push($commentsArr,$newComment);
                }
                $posts[$postIndex]->comments = json_encode($commentsArr);
            }
            
            for ($l=0; $l < count($users); $l++) {
                if ($users[$l]->id == $uID) {
                    if ($users[$l]->commentCount != null) {
                        $users[$l]->commentCount++;
                    } else {
                        $users[$l]->commentCount = 1;
                    }
                }
            }
        
            $json = json_encode($posts);
            
            if (Store::save('posts', json_decode($json)) && Store::save('users', $users)) {
                    $response = json_encode($newComment);  
                    sendMessage("Oh yeah! $uName just commented \"$comment\" on a post!");   
                    logAction($uName . " (user id " . $uID . ") commented \"$comment\" on post #" . $id);
            } else {
                $response = 0;
            }
                
        }
        
    } catch (Throwable $e) {
       //echo 'And my error is: ' . $e->getMessage();
    }
        
    
} else {
    $response = 0;
}

echo $response;



?>