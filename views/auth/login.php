<section class="py-5 auth-page">

    <div class="container">

        <div class="row justify-content-center">

            <div class="col-lg-6 col-xl-5">

                <div class="contact-form-card auth-card">

                    <div class="auth-switch" aria-label="Account options">
                        <span class="active" aria-current="page">
                            <i class="bi bi-box-arrow-in-right"></i>
                            Log In
                        </span>
                        <a href="register.php">
                            <i class="bi bi-person-plus-fill"></i>
                            Create Account
                        </a>
                    </div>

                    <div class="auth-heading">
                        <h2 class="fw-bold">Welcome Back</h2>
                        <p class="text-muted mb-0">Log in with your PUP student credentials.</p>
                    </div>

                    <?php if ($message !== ""): ?>

                        <div class="alert alert-<?= htmlspecialchars($messageType) ?>">
                            <?= htmlspecialchars($message) ?>
                        </div>

                    <?php endif; ?>


                    <form method="POST"
                          action="actions/process_login.php">

                        <div class="mb-3">

                            <label class="form-label" for="loginEmail">
                                PUP Webmail
                            </label>

                            <div class="input-group">
                                <span class="input-group-text">
                                    <i class="bi bi-envelope-fill"></i>
                                </span>
                                <input type="email"
                                       class="form-control"
                                       id="loginEmail"
                                       name="email"
                                       placeholder="name@iskolarngbayan.pup.edu.ph"
                                       pattern=".+@iskolarngbayan\.pup\.edu\.ph"
                                       title="Use your @iskolarngbayan.pup.edu.ph email address."
                                       autocomplete="email"
                                       required>
                            </div>

                        </div>

                        <div class="mb-4">

                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <label class="form-label mb-0" for="loginPassword">
                                    Password
                                </label>
                                <a href="forgot_password.php" class="small text-decoration-none">
                                    Forgot password?
                                </a>
                            </div>

                            <div class="input-group">
                                <span class="input-group-text">
                                    <i class="bi bi-lock-fill"></i>
                                </span>
                                <input type="password"
                                       class="form-control"
                                       id="loginPassword"
                                       name="password"
                                       placeholder="Enter your password"
                                       autocomplete="current-password"
                                       required>
                                <button class="btn btn-outline-secondary password-toggle"
                                        type="button"
                                        data-password-toggle="loginPassword"
                                        aria-label="Show password">
                                    <i class="bi bi-eye"></i>
                                </button>
                            </div>

                        </div>

                        <div class="form-check mb-3">
                            <input class="form-check-input"
                                   type="checkbox"
                                   id="rememberMe"
                                   name="remember_me"
                                   value="1">
                            <label class="form-check-label" for="rememberMe">
                                Remember me
                                <span class="text-muted small">(stay signed in for 30 days)</span>
                            </label>
                        </div>

                        <button type="submit"
                                class="btn btn-pup auth-submit w-100">

                            <i class="bi bi-box-arrow-in-right"></i>
                            Log In

                        </button>

                    </form>

                    <div class="auth-divider my-3">
                        <span>or</span>
                    </div>

                    <button type="button"
                            id="toggleEmailCodeLoginBtn"
                            class="btn btn-outline-pup w-100 fw-semibold">
                        <i class="bi bi-envelope-check-fill me-1"></i>
                        Sign in with Email Code
                    </button>

                    <form id="emailCodeLoginForm"
                          method="POST"
                          action="actions/process_otp_login.php"
                          class="mt-3 p-3 rounded-3 border bg-light d-none">
                        <input type="hidden" name="remember_me" id="otpLoginRememberMe" value="0">

                        <div class="mb-2">
                            <label class="form-label small fw-semibold mb-1" for="otpLoginEmail">
                                PUP Webmail
                            </label>
                            <div class="input-group input-group-sm">
                                <input type="email"
                                       class="form-control"
                                       id="otpLoginEmail"
                                       name="email"
                                       placeholder="name@iskolarngbayan.pup.edu.ph"
                                       pattern=".+@iskolarngbayan\.pup\.edu\.ph"
                                       required>
                                <button type="button"
                                        id="sendLoginOtpBtn"
                                        class="btn btn-outline-pup">
                                    Send Code
                                </button>
                            </div>
                        </div>

                        <p id="loginOtpStatus" class="small mb-2 d-none" role="status" aria-live="polite"></p>

                        <div class="mb-3">
                            <label class="form-label small fw-semibold mb-1" for="otpLoginCode">
                                6-Digit Sign-In Code
                            </label>
                            <input type="text"
                                   class="form-control form-control-sm"
                                   id="otpLoginCode"
                                   name="otp"
                                   inputmode="numeric"
                                   pattern="[0-9]{6}"
                                   maxlength="6"
                                   placeholder="Enter 6-digit code"
                                   autocomplete="one-time-code"
                                   required>
                        </div>

                        <button type="submit" class="btn btn-pup btn-sm w-100 fw-semibold">
                            <i class="bi bi-shield-lock-fill me-1"></i>
                            Verify &amp; Log In
                        </button>
                    </form>


                    <p class="text-center mt-4 mb-0">

                        Don't have an account?
                        <a href="register.php">Create an account</a>

                    </p>

                </div>

            </div>

        </div>

    </div>

</section>

