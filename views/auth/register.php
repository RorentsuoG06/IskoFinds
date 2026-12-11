<section class="py-5 auth-page">

    <div class="container">

        <div class="row justify-content-center">

            <div class="col-lg-6 col-xl-5">

                <div class="contact-form-card auth-card">

                    <div class="auth-switch" aria-label="Account options">
                        <a href="login.php">
                            <i class="bi bi-box-arrow-in-right"></i>
                            Log In
                        </a>
                        <span class="active" aria-current="page">
                            <i class="bi bi-person-plus-fill"></i>
                            Create Account
                        </span>
                    </div>

                    <div class="auth-heading">
                        <h2 class="fw-bold">Join IskoFinds</h2>
                        <p class="text-muted mb-0">Create your student account to get started.</p>
                    </div>

                    <?php if ($message !== ""): ?>

                        <div class="alert alert-<?= htmlspecialchars($messageType) ?>">
                            <?= htmlspecialchars($message) ?>
                        </div>

                    <?php endif; ?>


                    <form method="POST"
                          action="actions/process_register.php"
                          id="registerForm">

                        <div class="mb-3">

                            <label class="form-label" for="fullName">
                                Full Name
                            </label>

                            <input type="text"
                                   class="form-control"
                                   id="fullName"
                                   name="full_name"
                                   placeholder="Enter your full name"
                                   value="<?= htmlspecialchars($fullName) ?>"
                                   required>

                        </div>

                        <div class="mb-3">

                            <label class="form-label" for="registerEmail">
                                Email Address
                            </label>

                            <div class="input-group">
                                <span class="input-group-text">
                                    <i class="bi bi-envelope-fill"></i>
                                </span>
                                <input type="email"
                                       class="form-control"
                                       id="registerEmail"
                                       name="email"
                                       placeholder="e.g. name@iskolarngbayan.pup.edu.ph"
                                       value="<?= htmlspecialchars($email) ?>"
                                       pattern=".+@iskolarngbayan\.pup\.edu\.ph"
                                       title="Use your @iskolarngbayan.pup.edu.ph email address."
                                       autocomplete="email"
                                       required>
                            </div>
                            <div class="form-text auth-email-hint">
                                Must end with <strong>@iskolarngbayan.pup.edu.ph</strong>
                            </div>

                        </div>

                        <div class="mb-3">

                            <label class="form-label">
                                Password
                            </label>

                            <div class="input-group">
                                <span class="input-group-text">
                                    <i class="bi bi-lock-fill"></i>
                                </span>
                                <input type="password"
                                       class="form-control"
                                       id="registerPassword"
                                       name="password"
                                       placeholder="Minimum 6 characters"
                                       minlength="6"
                                       autocomplete="new-password"
                                       required>
                                <button class="btn btn-outline-secondary password-toggle"
                                        type="button"
                                        data-password-toggle="registerPassword"
                                        aria-label="Show password">
                                    <i class="bi bi-eye"></i>
                                </button>
                            </div>

                        </div>

                        <div class="mb-4">

                            <label class="form-label">
                                Confirm Password
                            </label>

                            <div class="input-group">
                                <span class="input-group-text">
                                    <i class="bi bi-shield-lock-fill"></i>
                                </span>
                                <input type="password"
                                       class="form-control"
                                       id="confirmPassword"
                                       name="confirm_password"
                                       placeholder="Re-enter password"
                                       minlength="6"
                                       autocomplete="new-password"
                                       required>
                                <button class="btn btn-outline-secondary password-toggle"
                                        type="button"
                                        data-password-toggle="confirmPassword"
                                        aria-label="Show confirm password">
                                    <i class="bi bi-eye"></i>
                                </button>
                            </div>

                        </div>

                        <div class="otp-preview mb-4<?= $showOtpBox ? '' : ' d-none' ?>" id="otpVerificationBox">
                            <div class="d-flex align-items-start gap-3">
                                <span class="otp-preview-icon">
                                    <i class="bi bi-patch-check-fill"></i>
                                </span>
                                <div>
                                    <h3>Email verification</h3>
                                    <p class="mb-3">
                                        Enter the 6-digit verification code sent to your PUP Webmail.
                                    </p>
                                    <div class="input-group">
                                        <input type="text"
                                               class="form-control"
                                               id="otpCode"
                                               name="otp"
                                               placeholder="6-digit OTP"
                                               inputmode="numeric"
                                               autocomplete="one-time-code"
                                               pattern="[0-9]{6}"
                                               maxlength="6"
                                               <?= $showOtpBox ? "required" : "" ?>
                                               aria-label="One-time password">
                                        <button class="btn btn-outline-pup"
                                                type="button"
                                                id="sendOtpBtn">
                                            <?= $showOtpBox ? "Resend OTP" : "Send OTP" ?>
                                        </button>
                                    </div>
                                    <div id="otpStatus" class="form-text mt-2" aria-live="polite"></div>
                                </div>
                            </div>
                        </div>

                        <button type="submit"
                                class="btn btn-pup auth-submit w-100"
                                id="registerSubmitBtn">

                            <i class="bi bi-person-check-fill"></i>
                            <?= $showOtpBox ? "Verify & Register Account" : "Register Account" ?>

                        </button>

                    </form>

                    <div class="auth-divider my-3">
                        <span>or</span>
                    </div>

                    <button type="button"
                            id="toggleEmailCodeLoginBtn"
                            class="btn btn-outline-pup w-100 fw-semibold">
                        <i class="bi bi-envelope-check-fill me-1"></i>
                        Sign in with Email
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
                            Verify &amp; Sign In
                        </button>
                    </form>

                    <p class="text-center mt-4 mb-0">
                        Already have an account?
                        <a href="login.php">Log in</a>
                    </p>

                </div>

            </div>

        </div>

    </div>

</section>

