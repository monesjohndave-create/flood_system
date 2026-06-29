<?php
set_time_limit(0);

// Fix: Separate the Windows device name from the stream path
$comPortName = "COM3"; 
$portPath    = "\\\\.\\" . $comPortName; 

// Fix: Your live InfinityFree URL
$apiUrl = "https://floodsystem.infinityfreeapp.com/api.php?action=create_record";

// This file holds the current reading so your web frontend can look at it instantly
$liveCacheFile = "C:\\xampp\\htdocs\\appdev_final\\live_status.json"; 

// --- DYNAMIC CONTROL VARIABLES ---
$lastDistance = 0.0;
$lastLevel = ""; 
$lastSentTime = 0;
$changeThreshold = 0.10; 
$dbHeartbeatInterval = 5;   // send every 5 seconds while debugging

echo "🤖 Initializing Dynamic Smart-Filter PHP Bridge Router...\n";

while (true) {
    if (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
        // Fix: Now correctly executes "mode COM3: BAUD=9600..."
        @exec("mode $comPortName: BAUD=9600 PARITY=n DATA=8 STOP=1 to=on xon=off odsr=off octs=off dtr=on rts=on");
    }

    echo "🔌 Attempting hardware handshake on $comPortName...\n";
    @$serialStream = fopen($portPath, "r+");
    stream_set_timeout($serialStream, 1);
stream_set_blocking($serialStream, true);

    if (!$serialStream) {
        echo "⏳ Hardware Link Offline. Re-trying in 3 seconds...\n";
        sleep(3);
        continue; 
    }

    echo "⏳ Arduino Booting... Waiting 3 seconds...\n";
    sleep(3);

    // CRITICAL FIX: Removed stream_set_blocking false. PHP will now wait until data is ready!
    echo "📡 Connection Secure! Anti-flood system fully operational.\n\n";

    while (true) {
        if (!is_resource($serialStream)) {
            echo "❌ [HARDWARE FAULT] Serial connection resource lost!\n";
            break; 
        }

       $lineInput = stream_get_line($serialStream, 1024, PHP_EOL);
        
        if ($lineInput !== false) {
            $lineInput = trim($lineInput);
            
            // Helpful debug print to prove data is coming in!
            echo "📥 Raw Data Received: " . $lineInput . "\n";
            
            if (strpos($lineInput, "DATA,") === 0) {
                $dataSegments = explode(",", $lineInput);
                
                if (count($dataSegments) >= 4) {
                    $distance = floatval($dataSegments[1]);
                    $barrier = intval($dataSegments[2]);
                    $level = trim($dataSegments[3]);
                    
                    $water_level = max(0, 9.4 - $distance);
                    $currentTime = time();
                    $distanceDifference = abs($distance - $lastDistance);
                    $timeSinceLastLog = $currentTime - $lastSentTime;
                    
                    // 1. ALWAYS write the absolute latest data to a local JSON file
                    $liveData = [
                        'DISTANCE'    => $distance,
                        'water_level' => round($water_level, 2),
                        'barrier'     => $barrier,
                        'scondition'  => $level,
                        'timestamp'   => date('H:i:s')
                    ];
                    @file_put_contents($liveCacheFile, json_encode($liveData));

                    // 2. DETERMINE IF WE SHOULD INSERT INTO THE MYSQL DATABASE
                    $insertToDatabase = true;

echo "\n==============================\n";
echo "FORCING DATABASE INSERT\n";
echo "==============================\n";
                    
                    // Rule A: Fast Response -> Hand moved!
                    if ($distanceDifference >= $changeThreshold && $timeSinceLastLog >= 2) {
                        echo "📈 [FAST RESPONSE] Movement detected (+-{$distanceDifference}cm). Logging to MySQL...\n";
                        $insertToDatabase = true;
                    }
                    
                    // Rule B: Status change occurred
                    if (strtoupper($level) !== strtoupper($lastLevel) && $timeSinceLastLog >= 2) {
                        echo "🚨 [STATUS CHANGE] Threat level transitioned from '{$lastLevel}' to '{$level}'. Forcing instant MySQL log...\n";
                        $insertToDatabase = true;
                    }
                    
                    // Rule C: Safe Heartbeat -> 5 minutes passed
                    if (($currentTime - $lastSentTime) >= $dbHeartbeatInterval) {
                        echo "⏱️ [LOG SAVED] 5-minute baseline log recorded to MySQL.\n";
                        $insertToDatabase = true;
                    }
                    
                    if ($insertToDatabase) {
                        $postArray = [
    'DISTANCE'    => $distance,
    'water_level' => round($water_level,2),
    'barrier'     => $barrier,
    'scondition'  => $level
];

echo "\nPOST DATA\n";
print_r($postArray);

$formData = http_build_query($postArray);
                        
                        $curlHook = curl_init($apiUrl);

curl_setopt($curlHook, CURLOPT_RETURNTRANSFER, true);
curl_setopt($curlHook, CURLOPT_POST, true);
curl_setopt($curlHook, CURLOPT_POSTFIELDS, $formData);

curl_setopt($curlHook, CURLOPT_HTTPHEADER, [
    "Content-Type: application/x-www-form-urlencoded"
]);

curl_setopt($curlHook, CURLOPT_TIMEOUT, 20);
curl_setopt($curlHook, CURLOPT_SSL_VERIFYPEER, false);
curl_setopt($curlHook, CURLOPT_SSL_VERIFYHOST, false);
curl_setopt($curlHook, CURLOPT_FOLLOWLOCATION, true);
curl_setopt($curlHook, CURLOPT_VERBOSE, true);

echo "\nSending request to:\n";
echo $apiUrl . PHP_EOL;

$response = curl_exec($curlHook);

echo "\n========= RESULT =========\n";

if ($response === false) {

    echo "CURL ERROR\n";
    echo curl_error($curlHook) . PHP_EOL;

} else {

    echo "HTTP STATUS : "
        . curl_getinfo($curlHook, CURLINFO_HTTP_CODE)
        . PHP_EOL;

    echo "RESPONSE\n";
    echo $response . PHP_EOL;
}

echo "==========================\n\n";

curl_close($curlHook);
                        
                        $lastDistance = $distance;
                        $lastLevel = $level; 
                        $lastSentTime = $currentTime;
                    }
                }
            }
        }
        usleep(20000); 
    }

    @fclose($serialStream);
    sleep(2);
}
?>