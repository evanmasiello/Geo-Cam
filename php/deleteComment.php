<?php
header("Access-Control-Allow-Origin: https://geocam.app");
header("Access-Control-Allow-Credentials: true");
require_once __DIR__ . "/store.php";
require_once __DIR__ . "/notify.php";





$response = 0;

if(isset($_POST["id"]) and isset($_POST["commentId"]) and isset($_POST["session"]) and Store::has('sessions')) {
    
    $session = $_POST["session"];
    
    $sessions = Store::all('sessions');
    
    $sessionHash = hash("sha256", $session, false);
    
    $validSession = false;
    
    
        
        
    
    try {
    
    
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
    
    if ($validSession) {
    
        $id = $_POST["id"];
        $commentId = $_POST["commentId"];
        $filename = "../posts/posts.json";
        $posts = Store::all('posts');
    
        $posts = array_values($posts);
        
        $commentFound = false;
        
        for ($i=0; $i < count($posts) && !$commentFound; $i++) {
            if ($posts[$i]->id == $id) {
                if (isset($posts[$i]->comments) && $posts[$i]->comments != null) {
                    $comments = json_decode($posts[$i]->comments);
                    for ($x=0; $x < count($comments) && !$commentFound; $x++) {
                        if ($comments[$x]->id == $commentId) {
                            $commentFound = true;
                            if ($comments[$x]->user != $uID) {
                                $response = "notYourComment";
                            } else {
                                $comments[$x]->hidden = true;
                                $commentAuthor = $comments[$x]->user;
                                $posts[$i]->comments = json_encode($comments);
                            }
                        }
                    }
                }
            }
        }

        if ($commentFound && $response != "notYourComment") {
            for ($l=0; $l < count($users); $l++) {
                if ($users[$l]->id == $commentAuthor) {
                    if ($users[$l]->commentCount != null) {
                        $users[$l]->commentCount = max(0, $users[$l]->commentCount - 1);
                    } else {
                        $users[$l]->commentCount = 0;
                    }
                }
            }

            $json = json_encode($posts);

            if (Store::save('posts', json_decode($json)) && Store::save('users', $users)) {
                $response = 1;
                sendMessage("Oh nah! $uName just deleted a comment!");
                logAction($uName . " (user id " . $uID . ") deleted comment #$commentId on post #" . $id);
            } else {
                $response = 0;
            }
        } else if ($response != "notYourComment") {
            $response = 0;
        }
            
        } else {
            $response = 0;
        }
        
    } catch (Throwable $e) {
       //echo 'And my error is: ' . $e->getMessage();
    }
        
    
} else {
    $response = 0;
}

echo $response;



?>