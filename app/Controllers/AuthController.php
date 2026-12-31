<?php

namespace App\Controllers;

use App\Services\AuthService;

class AuthController extends BaseController
{
    public function loginForm()
    {
        $auth = new AuthService();
        if ($auth->check()) {
            return redirect()->to('/app');
        }

        return view('login', [
            'adminConfigured' => $auth->adminConfigured(),
            'error' => session()->getFlashdata('auth_error'),
            'loginName' => (string) old('login_name'),
            'remember' => old('remember') === '1',
        ]);
    }

    public function login()
    {
        $auth = new AuthService();
        if ($auth->attemptLogin(
            (string) $this->request->getPost('login_name'),
            (string) $this->request->getPost('password'),
            $this->request->getPost('remember') === '1',
        )) {
            return redirect()->to('/app')->withCookies();
        }

        return redirect()
            ->back()
            ->withInput()
            ->with('auth_error', $auth->lastError());
    }

    public function logout()
    {
        (new AuthService())->logout();

        return redirect()->to('/login')->withCookies();
    }
}
