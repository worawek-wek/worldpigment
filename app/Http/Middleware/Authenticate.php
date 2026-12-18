<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Support\Facades\Auth;

class Authenticate
{
    /**
     * อนุญาตเมื่อ login แล้วไม่ว่าจะเป็น admin (web) หรือพนักงาน (emp)
     * ถ้าเป็นพนักงาน ให้ตั้ง guard 'emp' เป็นตัว active เพื่อให้ Auth::user() ทั้งแอปคืนค่า Emp
     */
    public function handle($request, Closure $next)
    {
        if (Auth::guard('web')->check()) {
            return $next($request);
        }

        if (Auth::guard('emp')->check()) {
            // พนักงานที่ถูกปิดใช้งาน (emp.is_active <> 'Y') ระหว่างที่ยัง login ค้างอยู่ → ออกจากระบบทันที (18/12/2569)
            // ด่านตอน login อยู่ที่ AuthController::login() (attempt พร้อม is_active = 'Y')
            if (Auth::guard('emp')->user()->is_active !== 'Y') {
                Auth::guard('emp')->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                if ($request->expectsJson() || $request->ajax()) {
                    return response()->json([
                        'status'  => 401,
                        'message' => 'บัญชีนี้ถูกปิดใช้งานแล้ว กรุณาติดต่อผู้ดูแลระบบ',
                    ], 401);
                }

                return redirect('login');
            }

            Auth::shouldUse('emp');
            return $next($request);
        }

        return redirect('login');
    }
}
