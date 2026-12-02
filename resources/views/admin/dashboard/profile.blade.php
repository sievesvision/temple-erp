{{-- Profile tab of /admin/dashboard (moved unchanged from dashboard.blade.php). --}}
        <!-- Admin Profile -->
        <div class="card border-0 shadow-sm rounded-4 p-4" style="background: white;">
            <h5 class="fw-bold mb-4"><i class="bi bi-person-circle text-warning me-2"></i>My Profile Information</h5>
            
            @if(session('success'))
                <div class="alert alert-success border-0 rounded-3 p-3 mb-4 shadow-sm" style="background: #e6f9f0; color: #1f7a52;">
                    <i class="bi bi-check-circle-fill me-2"></i> {{ session('success') }}
                </div>
            @endif

            @if(session('error'))
                <div class="alert alert-danger border-0 rounded-3 p-3 mb-4 shadow-sm" style="background: #ffebe6; color: #cc3300;">
                    <i class="bi bi-exclamation-triangle-fill me-2"></i> {{ session('error') }}
                </div>
            @endif

            @if ($errors->any())
                <div class="alert alert-danger border-0 rounded-3 p-3 mb-4 shadow-sm" style="background: #ffebe6; color: #cc3300;">
                    <ul class="mb-0">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <form action="{{ route('profile.update') }}" method="POST">
                @csrf
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Full Name</label>
                        <input type="text" name="name" class="form-control rounded-3" value="{{ auth()->user()->name }}" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Email Address</label>
                        <input type="email" class="form-control rounded-3" value="{{ auth()->user()->email }}" disabled>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Mobile Number</label>
                        <input type="text" name="mobile" class="form-control rounded-3" value="{{ auth()->user()->mobile }}" required>
                    </div>
                    <div class="col-md-12">
                        <div class="form-check form-switch mt-2">
                            <input class="form-check-input" type="checkbox" role="switch" name="two_factor_enabled" id="twoFactorEnabled" value="1" {{ auth()->user()->two_factor_enabled ? 'checked' : '' }}>
                            <label class="form-check-label fw-semibold" for="twoFactorEnabled">Enable email verification code (2FA) at login</label>
                            <div class="form-text">When enabled, you'll be emailed a 6-digit code to enter each time you log in, in addition to your password.</div>
                        </div>
                    </div>
                </div>
                <button type="submit" class="btn btn-warning rounded-pill px-5 fw-semibold mt-4" style="background: linear-gradient(135deg, #b8863a, #d4a05a); border:none; color: white;">Save Changes</button>
            </form>
        </div>
