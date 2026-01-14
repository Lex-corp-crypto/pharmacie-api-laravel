<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\Pharmacie;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Tymon\JWTAuth\Facades\JWTAuth;
use Tymon\JWTAuth\Exceptions\JWTException;

class AuthController extends Controller
{
    public function register(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'nom' => 'required|string|max:255',
            'prenom' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users',
            'telephone' => 'required|string|max:20',
            'password' => 'required|string|min:6|confirmed',
            'pharmacie_nom' => 'required|string|max:255',
            'pharmacie_adresse' => 'required|string|max:255',
            'pharmacie_telephone' => 'required|string|max:20',
            'pharmacie_ville' => 'required|string|max:255',
            'registre_commerce' => 'required|string|unique:pharmacies',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        // Création de la pharmacie
        $pharmacie = Pharmacie::create([
            'nom' => $request->pharmacie_nom,
            'adresse' => $request->pharmacie_adresse,
            'telephone' => $request->pharmacie_telephone,
            'email' => $request->email,
            'ville' => $request->pharmacie_ville,
            'registre_commerce' => $request->registre_commerce,
        ]);

        // Création de l'utilisateur (admin)
        $user = User::create([
            'nom' => $request->nom,
            'prenom' => $request->prenom,
            'email' => $request->email,
            'telephone' => $request->telephone,
            'role' => 'admin',
            'pharmacie_id' => $pharmacie->id,
            'password' => Hash::make($request->password),
        ]);

        $token = JWTAuth::fromUser($user);

        return response()->json([
            'message' => 'Inscription réussie',
            'user' => $user,
            'pharmacie' => $pharmacie,
            'token' => $token,
            'token_type' => 'bearer',
            'expires_in' => config('jwt.ttl') * 60
        ], 201);
    }

    public function login(Request $request)
    {
        $credentials = $request->only('email', 'password');

        try {
            if (!$token = JWTAuth::attempt($credentials)) {
                return response()->json(['error' => 'Email ou mot de passe incorrect'], 401);
            }
        } catch (JWTException $e) {
            return response()->json(['error' => 'Impossible de créer le token'], 500);
        }

        $user = JWTAuth::user();

        return response()->json([
            'message' => 'Connexion réussie',
            'user' => $user,
            'pharmacie' => $user->pharmacie,
            'token' => $token,
            'token_type' => 'bearer',
            'expires_in' => config('jwt.ttl') * 60
        ]);
    }

    public function logout()
    {
        try {
            JWTAuth::invalidate(JWTAuth::getToken());
            return response()->json(['message' => 'Déconnexion réussie']);
        } catch (JWTException $e) {
            return response()->json(['error' => 'Erreur lors de la déconnexion'], 500);
        }
    }

    public function refresh()
    {
        try {
            $token = JWTAuth::refresh(JWTAuth::getToken());
            return response()->json([
                'token' => $token,
                'token_type' => 'bearer',
                'expires_in' => config('jwt.ttl') * 60
            ]);
        } catch (JWTException $e) {
            return response()->json(['error' => 'Impossible de rafraîchir le token'], 401);
        }
    }

    public function me()
    {
        try {
            $user = JWTAuth::parseToken()->authenticate();
            return response()->json([
                'user' => $user,
                'pharmacie' => $user->pharmacie
            ]);
        } catch (JWTException $e) {
            return response()->json(['error' => 'Token invalide'], 401);
        }
    }
}
