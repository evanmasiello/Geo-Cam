<?php
header("Access-Control-Allow-Origin: https://geocam.app");
header("Access-Control-Allow-Credentials: true");
require_once __DIR__ . "/store.php";
require_once __DIR__ . "/notify.php";





if(isset($_POST["session"]) and Store::has('sessions') and isset($_POST["vis"]) and isset($_POST["postId"])) {
    
        $postId = $_POST["postId"];
        
        
        
            
        
        try {
        
        
        $session = $_POST["session"];
        
        $sessions = Store::all('sessions');
        
        $sessionHash = hash("sha256", $session, false);
        
        //$newUname = htmlspecialchars($_POST["newName"]);
        
        $validSession = false;
        
        //do shit to make sure that files are stored with good error messages
        //verify mail is unique and proper
        //save new user info and resent verification state
        
        $users = Store::all('users');
        
        //$passHash = hash("sha256", $_POST["pass"], false);
        
        for ($r=0; $r < count($sessions); $r++) {
            if ($sessionHash == $sessions[$r]->key && (time() - intval($sessions[$r]->time)) < 7776000) {
                $uID = $sessions[$r]->userId;
        
                for ($m=0; $m < count($users); $m++) {
                    if ($users[$m]->id == $uID) {
                        $validSession = true;
                        $userIdSave = $m;
                        //error_log("user ID save index: " . $userIdSave);
                        //error_log("user ID: " . $users[$m]->id);
                    }
                }
                
            }
        }
        
        if ($validSession) {
            
            //$nameUsed = false;
            
            //$users = Store::all('users');
                        
                        $posts = Store::all('posts');
                        
                        $changeValid = false;
                        
                        $savePostId;
                        
                        $postFound = false;
                        for ($x=0; $x < count($posts) && !$postFound; $x++) {
                            if ($posts[$x]->id == $postId) {
                                $postFound = true;
                                if ($posts[$x]->user != $uID) {
                                    $response = "notYourPost";
                                } else {
                                    if ($_POST["vis"] == "following") {
                                        $posts[$x]->visibility = "following";
                                        $visVar = "following";
                                    } elseif ($_POST["vis"] == "all-local") {
                                        $posts[$x]->visibility = "all-local";
                                        $visVar = "all-local";
                                    } else {
                                        $posts[$x]->visibility = "all";
                                        $visVar = "all";
                                    }
                                    $changeValid = true;
                                    $savePostId = $posts[$x]->id;
                                }
                            }
                        }
                        
                        if ($changeValid && Store::save('posts', $posts) and Store::save('users', $users)) {
                            $response = 1;
                            sendMessage("Whoops! " . $users[$userIdSave]->user . " just changed the visibility of a post!");
                            logAction($users[$userIdSave]->user . " (user id " . $users[$userIdSave]->id . ") just made post #" . $savePostId . " visibile to: " . $visVar);
                        }
        
        } else {
            $response = "badSession";
        }    
        
    } catch (Throwable $e) {
       //echo 'And my error is: ' . $e->getMessage();
    }
        

} else {
    $response = ""; //bad post";
}

echo $response;



?>