<?php
function getLocationName($lat, $lng) {
    if (!$lat || !$lng) return null;

    $url = "https://nominatim.openstreetmap.org/reverse?format=jsonv2&lat={$lat}&lon={$lng}&zoom=18";
    
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_USERAGENT, 'AttendanceSystem/1.0 (admin@example.com)');
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
    curl_setopt($ch, CURLOPT_TIMEOUT, 15); // Tinaasan natin sa 15 seconds
    
    $response = curl_exec($ch);
    curl_close($ch);
    
    if ($response === false || empty($response)) {
        return null; // Ibabalik sa null, hindi na mag-e-error
    }
    
    $data = json_decode($response, true);
    
    if (isset($data['name']) && !empty($data['name'])) {
        return $data['name'];
    }
    
    if (isset($data['display_name'])) {
        return $data['display_name'];
    }
    
    return null;
}