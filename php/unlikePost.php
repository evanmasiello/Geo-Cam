<?php
header("Access-Control-Allow-Origin: https://geocam.app");
header("Access-Control-Allow-Credentials: true");
require_once __DIR__ . "/store.php";
require_once __DIR__ . "/notify.php";





$response = 0;

if(isset($_POST["id"]) and isset($_POST["session"]) and Store::has('sessions')){
    
    
        
        
    
    try {
    
    
    $session = $_POST["session"];
    
    $sessions = Store::all('sessions');
    
    $sessionHash = hash("sha256", $session, false);
    
    $validSession = false;
    
    for ($r=0; $r < count($sessions); $r++) {
        if ($sessionHash == $sessions[$r]->key && (time() - intval($sessions[$r]->time)) < 7776000) {
            $uID = $sessions[$r]->userId;
            
            $users = Store::all('users');
    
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
        $posts = Store::all('posts');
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
        
        if (Store::save('posts', json_decode($json)) and Store::save('users', $users)) {
            $response = 1;
            
            
            sendMessage("Woah! " . $users[$userIDStore]->user . " just unliked a post! They have now liked " . count(json_decode($users[$userIDStore]->likes)) . " posts");
            logAction($users[$userIDStore]->user . " (user " . $users[$userIDStore]->id . ") unliked post #" . $_POST["id"] . " They've now liked " . count(json_decode($users[$userIDStore]->likes)) . " posts");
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