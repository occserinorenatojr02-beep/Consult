import { useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { useAuth } from '../context/AuthContext';

// Asa moadto ang faculty human mo-login (PHP page). Usba sa frontend/.env kung lahi ang path:
// VITE_FACULTY_HOME=/it304-3d-serino-renato/faculty/dashboard.php
const FACULTY_HOME = import.meta.env.VITE_FACULTY_HOME || '/faculty/dashboard.php';


// Faculty kung VITE_PORTAL=faculty O kung naay "faculty" ang domain name
const PORTAL =
  import.meta.env.VITE_PORTAL === 'faculty' ||
  window.location.hostname.includes('faculty')
    ? 'faculty'
    : 'student';

// Demo accounts (seed data). Tangtanga kini human sa demo.
const DEMO_ACCOUNTS = {
  faculty: { email: 'faculty@lcc.edu.ph', password: 'password' },
  student: { email: 'student@lcc.edu.ph', password: 'password' },
};

const styles = `
@import url('https://fonts.googleapis.com/css2?family=Public+Sans:wght@400;500;600;700&display=swap');

.login-page {
  --ink: #12233f;
  --ink-soft: #1c3459;
  --gold: #e3a82b;
  --text: #1f2937;
  --muted: #5b6676;
  --line: #d5dae2;
  --surface: #ffffff;
  --bg: #f4f6f9;
  --danger: #b42318;
  --danger-bg: #fef3f2;

  position: fixed;
  inset: 0;
  z-index: 10;
  overflow-y: auto;
  text-align: left;
  display: grid;
  grid-template-columns: minmax(320px, 5fr) 6fr;
  font-family: 'Public Sans', system-ui, -apple-system, 'Segoe UI', sans-serif;
  color: var(--text);
  background: var(--bg);
}

.login-page,
.login-page * {
  box-sizing: border-box;
}

/* Left brand panel */
.login-brand {
  background: linear-gradient(160deg, var(--ink) 0%, var(--ink-soft) 100%);
  color: #fff;
  padding: 3rem;
  display: flex;
  flex-direction: column;
  justify-content: space-between;
  border-right: 4px solid var(--gold);
}

.login-brand-inner {
  max-width: 26rem;
  margin-top: 4rem;
}

.login-logo {
  width: 3rem;
  height: 3rem;
  border-radius: 0.75rem;
  background: var(--gold);
  color: var(--ink);
  font-weight: 700;
  font-size: 1.1rem;
  display: grid;
  place-items: center;
  margin-bottom: 2rem;
}

.login-brand h1 {
  font-size: clamp(1.7rem, 2.6vw, 2.35rem);
  line-height: 1.2;
  font-weight: 600;
  letter-spacing: -0.02em;
  margin: 0 0 1rem;
}

.login-brand p {
  margin: 0;
  line-height: 1.6;
  color: rgba(255, 255, 255, 0.78);
  max-width: 24rem;
}

.login-brand small {
  color: rgba(255, 255, 255, 0.6);
  font-size: 0.82rem;
}

/* Right form panel */
.login-panel {
  display: grid;
  place-items: center;
  padding: 2rem 1.25rem;
}

.login-card {
  width: 100%;
  max-width: 25rem;
  background: var(--surface);
  border: 1px solid var(--line);
  border-radius: 0.875rem;
  padding: 2.25rem 2rem;
  box-shadow: 0 8px 28px rgba(18, 35, 63, 0.08);
}

.login-card header h2 {
  margin: 0 0 0.35rem;
  font-size: 1.5rem;
  font-weight: 600;
  letter-spacing: -0.01em;
  color: var(--ink);
}

.login-card header p {
  margin: 0 0 1.5rem;
  color: var(--muted);
  font-size: 0.93rem;
}

.login-error {
  background: var(--danger-bg);
  border: 1px solid #fda29b;
  color: var(--danger);
  border-radius: 0.5rem;
  padding: 0.7rem 0.9rem;
  font-size: 0.88rem;
  margin-bottom: 1.1rem;
}

/* Fields */
.login-field {
  margin-bottom: 1.1rem;
}

.login-field label {
  display: block;
  font-size: 0.88rem;
  font-weight: 500;
  margin-bottom: 0.4rem;
  color: var(--text);
}

.login-field input {
  width: 100%;
  box-sizing: border-box;
  height: 2.75rem;
  padding: 0 0.85rem;
  font: inherit;
  font-size: 0.95rem;
  color: var(--text);
  background: #fff;
  border: 1px solid var(--line);
  border-radius: 0.5rem;
  transition: border-color 0.15s, box-shadow 0.15s;
}

.login-field input::placeholder {
  color: #9aa3b0;
}

.login-field input:hover {
  border-color: #b7bfcb;
}

.login-field input:focus {
  outline: none;
  border-color: var(--ink);
  box-shadow: 0 0 0 3px rgba(227, 168, 43, 0.35);
}

.login-password {
  position: relative;
}

.login-password input {
  padding-right: 4.25rem;
}

.login-toggle {
  position: absolute;
  top: 50%;
  right: 0.4rem;
  transform: translateY(-50%);
  background: none;
  border: 0;
  border-radius: 0.375rem;
  padding: 0.4rem 0.6rem;
  font: inherit;
  font-size: 0.82rem;
  font-weight: 500;
  color: var(--ink-soft);
  cursor: pointer;
}

.login-toggle:hover {
  background: var(--bg);
}

.login-toggle:focus-visible {
  outline: 2px solid var(--ink);
  outline-offset: 1px;
}

/* Submit */
.login-submit {
  width: 100%;
  height: 2.9rem;
  margin-top: 0.4rem;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 0.6rem;
  font: inherit;
  font-weight: 600;
  font-size: 0.95rem;
  color: #fff;
  background: var(--ink);
  border: 0;
  border-radius: 0.5rem;
  cursor: pointer;
  transition: background 0.15s;
}

.login-submit:hover:not(:disabled) {
  background: var(--ink-soft);
}

.login-submit:focus-visible {
  outline: 3px solid rgba(227, 168, 43, 0.6);
  outline-offset: 2px;
}

.login-submit:disabled {
  opacity: 0.75;
  cursor: not-allowed;
}

.login-spinner {
  width: 1rem;
  height: 1rem;
  border: 2px solid rgba(255, 255, 255, 0.4);
  border-top-color: #fff;
  border-radius: 50%;
  animation: login-spin 0.7s linear infinite;
}

@keyframes login-spin {
  to { transform: rotate(360deg); }
}

.login-footer {
  margin: 1.4rem 0 0;
  text-align: center;
  font-size: 0.9rem;
  color: var(--muted);
}

.login-footer a {
  color: var(--ink);
  font-weight: 600;
  text-decoration: underline;
  text-underline-offset: 3px;
}

.login-footer a:hover {
  color: var(--ink-soft);
}

/* Demo account box */
.login-demo {
  margin-top: 1.5rem;
  padding: 0.9rem 1rem;
  background: var(--bg);
  border: 1px dashed #b7bfcb;
  border-radius: 0.625rem;
}

.login-demo-head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 0.75rem;
  margin-bottom: 0.6rem;
}

.login-demo-title {
  font-size: 0.78rem;
  font-weight: 700;
  letter-spacing: 0.05em;
  text-transform: uppercase;
  color: var(--ink);
}

.login-demo-list {
  margin: 0;
  display: grid;
  gap: 0.35rem;
}

.login-demo-list div {
  display: flex;
  justify-content: space-between;
  gap: 0.75rem;
  font-size: 0.86rem;
}

.login-demo-list dt {
  color: var(--muted);
}

.login-demo-list dd {
  margin: 0;
  font-weight: 600;
  color: var(--text);
  word-break: break-all;
  text-align: right;
}

/* Tablet and mobile: stack, compact brand header */
@media (max-width: 820px) {
  .login-page {
    grid-template-columns: 1fr;
    grid-template-rows: auto 1fr;
  }

  .login-brand {
    padding: 1.5rem 1.5rem 1.75rem;
    border-right: 0;
    border-bottom: 4px solid var(--gold);
  }

  .login-brand-inner {
    margin-top: 0;
  }

  .login-logo {
    margin-bottom: 1rem;
    width: 2.5rem;
    height: 2.5rem;
  }

  .login-brand p,
  .login-brand small {
    display: none;
  }
}

@media (max-width: 420px) {
  .login-card {
    padding: 1.75rem 1.25rem;
  }
}

@media (prefers-reduced-motion: reduce) {
  .login-spinner { animation-duration: 1.6s; }
  .login-field input,
  .login-submit { transition: none; }
}
`;

export default function Login() {
  const { login, logout } = useAuth();
  const navigate = useNavigate();
  const role = PORTAL; // fixed sa domain: wala nay tabs
  const isFaculty = role === 'faculty';
  const demo = DEMO_ACCOUNTS[role];
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const [showPassword, setShowPassword] = useState(false);
  const [error, setError] = useState('');
  const [submitting, setSubmitting] = useState(false);

  const handleSubmit = async (e) => {
    e.preventDefault();
    setError('');
    setSubmitting(true);
    try {
      const res = await login(email, password);
      const actual = res.user.role === 'faculty' ? 'faculty' : 'student';

      // Sayop nga portal: i-logout ang session ug pasidaan
      if (actual !== role) {
        try { await logout(); } catch { /* ignore */ }
        setError(
          actual === 'faculty'
            ? 'This is a faculty account. Please use the Faculty portal to sign in.'
            : 'This is a student account. Please use the Student portal to sign in.'
        );
        return;
      }

      if (actual === 'faculty') {
        // Gikan sa api/login.php ang tibuok address; ang .env mao ra ang backup
        window.location.href =
          res.redirect && res.redirect.startsWith('http') ? res.redirect : FACULTY_HOME;
      } else {
        navigate('/student/dashboard');
      }
    } catch (err) {
      setError(err.message);
    } finally {
      setSubmitting(false);
    }
  };

  return (
    <>
      <style>{styles}</style>
      <main className="login-page">
        <aside className="login-brand">
          <div className="login-brand-inner">
            <div className="login-logo" aria-hidden="true">IT</div>
            {isFaculty ? (
              <>
                <h1>Manage your consultation hours, without the back-and-forth.</h1>
                <p>
                  Set your available slots, review student bookings, and keep
                  your consultation schedule in one place.
                </p>
              </>
            ) : (
              <>
                <h1>Book time with your faculty, without the back-and-forth.</h1>
                <p>
                  Check available consultation slots, reserve one, and keep track
                  of your appointments in one place.
                </p>
              </>
            )}
          </div>
          <small>IT304 Faculty Consultation Booking System</small>
        </aside>

        <section className="login-panel">
          <div className="login-card">
            <header>
              <h2>{isFaculty ? 'Faculty sign in' : 'Student sign in'}</h2>
              <p>
                {isFaculty
                  ? 'Sign in to manage your slots and student bookings.'
                  : 'Sign in to book and manage your consultations.'}
              </p>
            </header>

            {error && (
              <div className="login-error" role="alert">
                {error}
              </div>
            )}

            <form onSubmit={handleSubmit}>
              <div className="login-field">
                <label htmlFor="email">Email</label>
                <input
                  id="email"
                  type="email"
                  value={email}
                  onChange={(e) => setEmail(e.target.value)}
                  required
                  autoComplete="email"
                  placeholder={isFaculty ? 'faculty@lcc.edu.ph' : 'student@lcc.edu.ph'}
                />
              </div>

              <div className="login-field">
                <label htmlFor="password">Password</label>
                <div className="login-password">
                  <input
                    id="password"
                    type={showPassword ? 'text' : 'password'}
                    value={password}
                    onChange={(e) => setPassword(e.target.value)}
                    required
                    autoComplete="current-password"
                    placeholder="Enter your password"
                  />
                  <button
                    type="button"
                    className="login-toggle"
                    onClick={() => setShowPassword((s) => !s)}
                    aria-pressed={showPassword}
                  >
                    {showPassword ? 'Hide' : 'Show'}
                  </button>
                </div>
              </div>

              <button type="submit" className="login-submit" disabled={submitting}>
                {submitting && <span className="login-spinner" aria-hidden="true" />}
                {submitting ? 'Signing in…' : 'Sign in'}
              </button>
            </form>

            <p className="login-footer">
              {isFaculty ? 'New faculty? ' : 'New student? '}
              <Link to="/register">Create an account</Link>
            </p>

            <div className="login-demo" aria-label="Demo account">
              <div className="login-demo-head">
                <span className="login-demo-title">Demo account</span>
              </div>
              <dl className="login-demo-list">
                <div>
                  <dt>Email</dt>
                  <dd>{demo.email}</dd>
                </div>
                <div>
                  <dt>Password</dt>
                  <dd>{demo.password}</dd>
                </div>
              </dl>
            </div>
          </div>
        </section>
      </main>
    </>
  );
}