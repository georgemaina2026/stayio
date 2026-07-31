<?php
// app/Http/Controllers/AuthController.php

class AuthController {
    
    public function login(Request $request): void {
        $username = $request->input('username');
        $password = $request->input('password');
        $device = $request->input('device', 'web'); // web, tablet, mobile
        
        $user = User::where('username', $username)->where('is_active', true)->first();
        
        if (!$user || !password_verify($password, $user->password_hash)) {
            http_response_code(401);
            echo json_encode(['error' => 'Invalid credentials']);
            return;
        }
        
        // Load role permissions
        $permissions = json_decode($user->role->permissions ?? '[]', true);
        
        $jwtService = new JWTService();
        $tokens = $jwtService->generateTokenPair($user->id, [
            'permissions' => $permissions,
            'department' => $user->department,
            'outlet_id' => $user->outlet_id,
            'device' => $device
        ]);
        
        // Audit log
        AuditLog::create([
            'user_id' => $user->id,
            'action' => 'LOGIN',
            'entity_type' => 'user',
            'entity_id' => $user->id,
            'ip_address' => $_SERVER['REMOTE_ADDR'] ?? null
        ]);
        
        echo json_encode([
            'access_token' => $tokens['access_token'],
            'refresh_token' => $tokens['refresh_token'],
            'expires_in' => $tokens['expires_in'],
            'user' => [
                'id' => $user->id,
                'name' => $user->full_name,
                'username' => $user->username,
                'department' => $user->department,
                'role' => $user->role->name,
                'permissions' => $permissions
            ]
        ]);
    }
    
    public function refresh(Request $request): void {
        $refreshToken = $request->input('refresh_token');
        $jwtService = new JWTService();
        
        try {
            $tokens = $jwtService->refreshAccessToken($refreshToken);
            echo json_encode($tokens);
        } catch (\Exception $e) {
            http_response_code(401);
            echo json_encode(['error' => $e->getMessage()]);
        }
    }
    
    public function logout(Request $request): void {
        $authHeader = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
        if (preg_match('/Bearer\s(\S+)/', $authHeader, $matches)) {
            $jwtService = new JWTService();
            try {
                $decoded = $jwtService->decodeToken($matches[1]);
                $jwtService->revokeToken($decoded->jti);
            } catch (\Exception $e) {
                // Token may already be invalid
            }
        }
        
        echo json_encode(['message' => 'Logged out successfully']);
    }
}
?>