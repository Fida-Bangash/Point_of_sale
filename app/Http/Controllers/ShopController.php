<?php

namespace App\Http\Controllers;

use App\Services\ServerAccounts;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;
use RuntimeException;

/** Super Admin only (route middleware can:shops.manage). */
class ShopController extends Controller
{
    public function __construct(private readonly ServerAccounts $server)
    {
    }

    public function index()
    {
        try {
            $shops = $this->server->shops();
            $error = null;
        } catch (RuntimeException $e) {
            $shops = [];
            $error = $e->getMessage();
        }

        return view('pages.shops', compact('shops', 'error'));
    }

    public function store(Request $request)
    {
        $request->merge([
            'shop_code'   => strtoupper(trim((string) $request->input('shop_code'))),
            'admin_email' => strtolower(trim((string) $request->input('admin_email'))),
        ]);

        $data = $request->validate([
            'shop_name'      => ['required', 'string', 'max:255'],
            'shop_code'      => ['required', 'string', 'max:50', 'regex:/^[A-Z0-9_-]+$/'],
            'admin_name'     => ['required', 'string', 'max:255'],
            'admin_email'    => ['required', 'email:rfc', 'max:255'],
            'admin_phone'    => ['nullable', 'regex:/^03\d{9}$/'],
            'admin_password' => ['required', 'confirmed', Password::defaults()],
        ]);

        try {
            $this->server->createShop($data);
        } catch (RuntimeException $e) {
            return back()->withErrors(['shop_code' => $e->getMessage()])->withInput();
        }

        return back()->with('status', 'Shop created. Give the Admin email and password to your client.');
    }

    public function toggle(int $shop)
    {
        try {
            $this->server->toggleShop($shop);
        } catch (RuntimeException $e) {
            return back()->withErrors(['shop' => $e->getMessage()]);
        }

        return back()->with('status', 'Shop status changed.');
    }

    public function resetPassword(Request $request, int $shop)
    {
        $data = $request->validate(['password' => ['required', 'confirmed', Password::defaults()]]);

        try {
            $this->server->resetShopPassword($shop, $data['password']);
        } catch (RuntimeException $e) {
            return back()->withErrors(['password' => $e->getMessage()]);
        }

        return back()->with('status', 'Admin password changed.');
    }
}