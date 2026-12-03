<?php
header("Access-Control-Allow-Origin: https://geocam.app");
header("Access-Control-Allow-Credentials: true");
require_once __DIR__ . "/store.php";
require_once __DIR__ . "/notify.php";

require_once __DIR__ . "/passwordHelpers.php";





$response = "";

if(isset($_POST["session"]) and Store::has('sessions') and isset($_POST["pass"])) {
        
        
        
        //error_log("in 1");
        
            
        
        try {
        
        //error_log("in 2");
        
        
        $session = $_POST["session"];
        
        $sessions = Store::all('sessions');
        
        $sessionHash = hash("sha256", $session, false);
        
        // $newUname = htmlspecialchars($_POST["newName"]);
        
        $validSession = false;
        
        //do shit to make sure that files are stored with good error messages
        //verify mail is unique and proper
        //save new user info and resent verification state
        
        $users = Store::all('users');
        
        
        for ($r=0; $r < count($sessions); $r++) {
            if ($sessionHash == $sessions[$r]->key && (time() - intval($sessions[$r]->time)) < 7776000) {
                $uID = $sessions[$r]->userId;
        
                for ($m=0; $m < count($users); $m++) {
                    if ($users[$m]->id == $uID and verifyPassword($_POST["pass"], $users[$m]->pass)) {
                        $validSession = true;
                        $userIdSave = $m;
                        //error_log("in 3");
                        ////error_log("user ID save index: " . $userIdSave);
                        ////error_log("user ID: " . $users[$m]->id);
                    }
                }
                
            }
        }
        
        if ($validSession) {
            
            //error_log("in 4");
            
            $nameUsed = false;
            
            //$users = Store::all('users');
            
                for ($i=0; $i < count($users); $i++) {
                    
                    ////error_log("user id: " . $users[$i]->id);
                    ////error_log("uID: " . $uID);
                    ////error_log("pass: " . $users[$i]->pass);
                    ////error_log("old pass: " . $oldPass);
                    
                    if ($users[$i]->id == $uID) {
                        
                        //error_log("in 4.5");
                        
                        $indexSave = $i;
                        
                        $userName = $users[$i]->user;
                        
                        $userLikes = json_decode($users[$i]->likes);
                        
                        $posts = Store::all('posts');
                        
                        for ($x=0; $x < count($posts); $x++) {
                            
                            if (in_array($posts[$x]->id, $userLikes)) {
                                if ($posts[$x]->likes != 0) {
                                    $posts[$x]->likes--;
                                }
                            }
                            
                            if ($posts[$x]->user == $uID) { 
                                $posts[$x]->user = -1;
                                $posts[$x]->hidden = true;
                                $postId = $posts[$x]->id;
                                $imageName = ($posts[$x]->image ?? null) ?: ('post' . $postId . '.png');
                                chmod("../posts/" . $imageName, 0640);
                                //error_log("in 5");
                            }
                            if (property_exists($posts[$x], "comments") && $posts[$x]->comments != null) {
                                $commentsArr = json_decode($posts[$x]->comments);
                                for ($c=0; $c < count($commentsArr); $c++) {
                                    if ($commentsArr[$c]->user == $uID) {
                                        $commentsArr[$c]->hidden = true;
                                        $commentsArr[$c]->user = -1;
                                    }
                                }
                                $posts[$x]->comments = json_encode($commentsArr);
                                //error_log("in 6");
                            }
                        }
            
                        $nameSesh = "sessions";
                        $file_nameSesh = $nameSesh . '.json';
                       
                        $locationSesh = $file_nameSesh;
                        
                        if (Store::has('sessions')) {
                            
                            //error_log("in 7");
                            
                            $jsonDataSesh = json_encode(Store::all('sessions'));
                            
                            $jsonArraySesh = json_decode($jsonDataSesh);
                            
                            for ($x=0; $x < count($jsonArraySesh); $x++) {
                                if ($jsonArraySesh[$x]->userId == $uID) unset($jsonArraySesh[$x]);
                                //sendUpdate("Oh no! " + document.getElementById("name").innerHTML + " deleted their account!");
                                // $url = file_get_contents("discord.txt");
                                // $data = json_encode("message Test");
                                // // use key 'http' even if you send the request to https://...
                                // $options = array(
                                //     'http' => array(
                                //         'header'  => "Content-type: application/json\r\n",
                                //         'method'  => 'POST',
                                //         'body' => $data
                                //     )
                                // );
                                // $context  = stream_context_create($options);
                                // $result = file_get_contents($url, false, $context);
                                //if ($result === FALSE) { /* Handle error */ }
                                
                                //var_dump($result);
                            }
                            
                            $jsonArraySesh = array_values($jsonArraySesh);
                        }
                        
                        array_splice($users, $i, 1);
                        
                        ////error_log("user that was deleted " . $users[$i]->user);
                        
                        $usersJson = json_encode(array_values($users));
                        
                        ////error_log("new json Users = " . $usersJson);
                        
                        if (Store::save('posts', $posts) and Store::save('users', json_decode($usersJson)) and Store::save('sessions', $jsonArraySesh)) {
                            $response = 1;
                            //error_log("in 8");
                            sendMessage("Oh no! " . $userName . " deleted their account!");
                            logAction($userName . " (user id " . $uID . ") deleted their account");
                        }
                        
                    }
                    
                }
        
        } else {
            $response = "badSession";
            //error_log("in 9");
        }    
        
    } catch (Throwable $e) {
       //echo 'And my error is: ' . $e->getMessage();
       //error_log($e);
       //error_log("in 10");
    }
        

} else {
    $response = ""; //bad post";
    //error_log("in 11");
}

echo $response;



?>