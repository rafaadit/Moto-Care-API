<?php

namespace App\Http\Controllers\Api;

use App\Models\User;
use App\Models\Branch;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AuthController extends ApiController
{
    public function register(Request $r)
    {
        $r->merge(['email'=>strtolower(trim((string) $r->input('email')))]);
        $data = $r->validate(['name'=>'required|string|max:150','email'=>'required|email|max:254|unique:users,email','phone'=>'required|string|max:20|unique:users,phone','password'=>'required|string|min:10|max:72|confirmed','device_name'=>'nullable|string|max:100']);
        $user = DB::transaction(function () use ($data) {
            $user = User::create(collect($data)->except('device_name')->all());
            $user->assignRole('customer');
            return $user;
        });
        return $this->ok($this->token($user, $data['device_name'] ?? 'mobile'), 'Account created', 201);
    }

    public function login(Request $r)
    {
        $data = $r->validate(['email'=>'required|email','password'=>'required|string|max:72','device_name'=>'nullable|string|max:100']);
        $user = User::where('email', strtolower(trim($data['email'])))->first();
        if (!$user || !Hash::check($data['password'], $user->password) || !$user->status) {
            throw ValidationException::withMessages(['email'=>['Invalid credentials.']]);
        }
        abort_unless($user->hasAnyRole(['customer','branch-admin','super-admin']),403,'Role not assigned.');
        if ($user->hasRole('branch-admin')) abort_unless($user->managedBranch()->where('status',true)->exists(),403,'Branch inactive.');
        $user->forceFill(['last_login_at'=>now()])->save();
        return $this->ok($this->token($user, $data['device_name'] ?? 'client'), 'Logged in');
    }

    private function token(User $user, string $device): array
    {
        return ['token'=>$user->createToken($device, ['*'], now()->addDays(7))->plainTextToken,'token_type'=>'Bearer','expires_in'=>604800,'user'=>$this->profile($user)];
    }

    private function profile(User $user): array
    {
        return [...$user->only(['id','name','email','phone','gender','birth_date','avatar','status','managed_branch_id','default_branch_id','created_at']), 'roles'=>$user->getRoleNames()->values()->all(),'managed_branch'=>$user->managedBranch];
    }

    public function me(Request $r)
    {
        $user=$r->user();
        $profile=$this->profile($user);
        if ($r->boolean('include_branches') && $user->hasRole('super-admin')) {
            $profile['branches']=Branch::select('id','name','status')->orderBy('name')->get();
        }
        return $this->ok($profile);
    }

    public function update(Request $r)
    {
        $user = $r->user();
        if ($r->has('email')) $r->merge(['email'=>strtolower(trim((string)$r->input('email')))]);
        $data = $r->validate(['name'=>'sometimes|required|string|max:150','email'=>['sometimes','required','email','max:254',Rule::unique('users','email')->ignore($user->id)],'default_branch_id'=>['sometimes','nullable','integer',Rule::exists('branches','id')->where('status',true)->whereNull('deleted_at')],'phone'=>['sometimes','required','string','max:20',Rule::unique('users','phone')->ignore($user->id)],'gender'=>'nullable|in:male,female','birth_date'=>'nullable|date|before_or_equal:today','avatar'=>'nullable|url|max:2048']);
        $user->update($data);
        return $this->ok($this->profile($user));
    }

    public function logout(Request $r)
    {
        $r->user()->currentAccessToken()->delete();
        return $this->ok(null, 'Logged out');
    }

    public function changePassword(Request $r)
    {
        $data = $r->validate(['current_password'=>'required|string','password'=>'required|string|min:10|max:72|confirmed']);
        $user = $r->user();
        abort_unless(Hash::check($data['current_password'],$user->password),422,'Current password is incorrect.');
        $user->update(['password'=>$data['password']]);
        $user->tokens()->delete();
        return $this->ok(null,'Password changed; sign in again.');
    }

    public function forgot(Request $r)
    {
        $data = $r->validate(['email'=>'required|email']);
        Password::sendResetLink(['email'=>strtolower($data['email'])]);
        return $this->ok(null,'If the account exists, reset instructions will be sent.');
    }

    public function reset(Request $r)
    {
        $data = $r->validate(['email'=>'required|email','token'=>'required|string','password'=>'required|string|min:10|max:72|confirmed']);
        $data['email'] = strtolower($data['email']);
        $status = Password::reset($data, function (User $user, string $password) {
            $user->forceFill(['password'=>$password,'remember_token'=>Str::random(60)])->save();
            $user->tokens()->delete();
        });
        abort_unless($status === Password::PASSWORD_RESET,422,'Reset token is invalid or expired.');
        return $this->ok(null,'Password reset successfully.');
    }
}
