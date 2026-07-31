<?php
// app/Services/Auth/JWTService.php

use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Firebase\JWT\ExpiredException;
use Firebase\JWT\SignatureInvalidException;

class JWTService {
    
    private string $secret;
    private string $issuer;
    private string $audience;
    private string $algorithm;
    private int $accessTtl;
    private int $refreshTtl;
    
    public function __construct() {
        $config = require __DIR__ . '/../../../config/jwt.php';
        $this->secret = $config['secret'];
        $this->issuer = $config['issuer'];
        $this->audience = $config['audience'];
        $this->algorithm = $config['algorithm'];
        $this->accessTtl = $config['access_ttl'];
        $this->refreshTtl = $config['refresh_ttl'];
    }
    
    public function generateTokenPair(int $userId, array $claims = []): array {
        $now = time();
        $jti = bin2hex(random_bytes(16));
        
        $accessPayload = [
            'iss' => $this->issuer,
            'aud' => $this->audience,
            'iat' => $now,
            'nbf' => $now,
            'exp' => $now + $this->accessTtl,
            'sub' => $userId,
            'jti' => $jti,
            'type' => 'access',
            'permissions' => $claims['permissions'] ?? [],
            'department' => $claims['department'] ?? null,
            'outlet_id' => $claims['outlet_id'] ?? null
        ];
        
        $refreshPayload = [
            'iss' => $this->issuer,
            'aud' => $this->audience,
            'iat' => $now,
            'exp' => $now + $this->refreshTtl,
            'sub' => $userId,
            'jti' => $jti,
            'type' => 'refresh'
        ];
        
        // Store refresh token hash in DB for revocation
        $refreshHash = hash('sha256', $jti);
        RefreshToken::create([
            'user_id' => $userId,
            'token_jti' => $jti,
            'token_hash' => $refreshHash,
            'expires_at' => date('Y-m-d H:i:s', $now + $this->refreshTtl),
            'ip_address' => $_SERVER['REMOTE_ADDR'] ?? null,
            'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? null
        ]);
        
        return [
            'access_token' => JWT::encode($accessPayload, $this->secret, $this->algorithm),
            'refresh_token' => JWT::encode($refreshPayload, $this->secret, $this->algorithm),
            'expires_in' => $this->accessTtl,
            'token_type' => 'Bearer'
        ];
    }
    
    public function decodeToken(string $token): \stdClass {
        return JWT::decode($token, new Key($this->secret, $this->algorithm));
    }
    
    public function validateAccessToken(string $token): \stdClass {
        $decoded = $this->decodeToken($token);
        
        if ($decoded->type !== 'access') {
            throw new \Exception('Invalid token type');
        }
        
        return $decoded;
    }
    
    public function refreshAccessToken(string $refreshToken): array {
        try {
            $decoded = $this->decodeToken($refreshToken);
            
            if ($decoded->type !== 'refresh') {
                throw new \Exception('Invalid refresh token');
            }
            
            // Check if refresh token is revoked
            $stored = RefreshToken::where('token_jti', $decoded->jti)
                ->where('revoked', false)
                ->where('expires_at', '>', now())
                ->first();
            
            if (!$stored) {
                throw new \Exception('Refresh token revoked or expired');
            }
            
            // Rotate: revoke old, issue new pair
            $stored->update(['revoked' => true]);
            
            $user = User::findOrFail($decoded->sub);
            return $this->generateTokenPair($user->id, [
                'permissions' => $user->role->permissions,
                'department' => $user->department,
                'outlet_id' => $user->outlet_id
            ]);
            
        } catch (ExpiredException $e) {
            throw new \Exception('Refresh token expired. Please login again.');
        }
    }
    
    public function revokeToken(string $jti): void {
        RefreshToken::where('token_jti', $jti)->update(['revoked' => true]);
    }
    
    public function revokeAllUserTokens(int $userId): void {
        RefreshToken::where('user_id', $userId)->update(['revoked' => true]);
    }
}
?>