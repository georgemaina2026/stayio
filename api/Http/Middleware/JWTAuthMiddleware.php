<?php
// app/Http/Middleware/JWTAuthMiddleware.php

class JWTAuthMiddleware {
    
    public function handle($request, callable $next, ?string $requiredPermission = null) {
        $authHeader = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
        
        if (!preg_match('/Bearer\s(\S+)/', $authHeader, $matches)) {
            http_response_code(401);
            echo json_encode(['error' => 'Authorization header missing']);
            exit;
        }
        
        $token = $matches[1];
        $jwtService = new JWTService();
        
        try {
            $decoded = $jwtService->validateAccessToken($token);
            
            // Attach user to request
            $request['auth_user_id'] = $decoded->sub;
            $request['auth_permissions'] = $decoded->permissions ?? [];
            $request['auth_department'] = $decoded->department ?? null;
            
            // Permission check
            if ($requiredPermission && !in_array($requiredPermission, $decoded->permissions)) {
                http_response_code(403);
                echo json_encode(['error' => 'Forbidden: ' . $requiredPermission . ' required']);
                exit;
            }
            
            // Department-based route guards
            if ($decoded->department && !$this->canAccessRoute($request, $decoded->department)) {
                http_response_code(403);
                echo json_encode(['error' => 'Department access denied']);
                exit;
            }
            
            return $next($request);
            
        } catch (ExpiredException $e) {
            http_response_code(401);
            echo json_encode(['error' => 'Token expired', 'code' => 'TOKEN_EXPIRED']);
            exit;
        } catch (SignatureInvalidException $e) {
            http_response_code(401);
            echo json_encode(['error' => 'Invalid token signature']);
            exit;
        } catch (\Exception $e) {
            http_response_code(401);
            echo json_encode(['error' => $e->getMessage()]);
            exit;
        }
    }
    
    private function canAccessRoute(array $request, string $department): bool {
        $route = $_SERVER['REQUEST_URI'] ?? '';
        
        $departmentRoutes = [
            'FRONT_OFFICE' => ['^/api/reservations', '^/api/rooms', '^/api/guests', '^/api/folios'],
            'HOUSEKEEPING' => ['^/api/housekeeping', '^/api/rooms/status'],
            'F&B' => ['^/api/fb', '^/api/kds', '^/api/inventory/stock'],
            'ACCOUNTING' => ['^/api/folios', '^/api/night-audit', '^/api/reports'],
            'MANAGEMENT' => ['^/api/'],
            'IT' => ['^/api/']
        ];
        
        $allowed = $departmentRoutes[$department] ?? [];
        foreach ($allowed as $pattern) {
            if (preg_match('#' . $pattern . '#', $route)) return true;
        }
        return false;
    }
}
?>