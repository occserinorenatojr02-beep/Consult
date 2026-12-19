import { useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { useAuth } from '../context/AuthContext';

// Faculty kung VITE_PORTAL=faculty O kung naay "faculty" ang domain name
const PORTAL =
  import.meta.env.VITE_PORTAL === 'faculty' ||
  window.location.hostname.includes('faculty')
    ? 'faculty'
    : 'student';

// Asa moadto ang faculty human mo-register (PHP page)
const FACULTY_HOME = import.meta.env.VITE_FACULTY_HOME || '/faculty/dashboard.php';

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

/* Register extras */
.login-row {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 0.9rem;
}

.login-hint {
  margin: 0.35rem 0 0;
  font-size: 0.8rem;
  color: var(--muted);
}

@media (max-width: 420px) {
  .login-row {
    grid-template-columns: 1fr;
    gap: 0;
  }
}
`;

export default function Register() {
  const { register } = useAuth();
  const navigate = useNavigate();
  const isFaculty = PORTAL === 'faculty';
  const [form, setForm] = useState({
    full_name: '',
    student_id: '',
    department: isFaculty ? 'IT Department' : 'BSIT-3D',
    email: '',
    password: '',
  });
  const [showPassword, setShowPassword] = useState(false);
  const [error, setError] = useState('');
  const [submitting, setSubmitting] = useState(false);

  const handleChange = (e) => setForm({ ...form, [e.target.name]: e.target.value });

  const handleSubmit = async (e) => {
    e.preventDefault();
    setError('');
    setSubmitting(true);
    try {
      // Ang backend (APP_ROLE) mao ang mag-desisyon kung student o faculty ang account
      await register(form);
      if (isFaculty) {
        window.location.href = FACULTY_HOME;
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
                <h1>Create your faculty account and start managing consultations.</h1>
                <p>
                  Register once, then set your available slots and review
                  student bookings whenever you need.
                </p>
              </>
            ) : (
              <>
                <h1>Create your account and start booking consultations.</h1>
                <p>
                  Register once with your student details, then reserve time with
                  your faculty whenever you need guidance.
                </p>
              </>
            )}
          </div>
          <small>IT304 Faculty Consultation Booking System</small>
        </aside>

        <section className="login-panel">
          <div className="login-card">
            <header>
              <h2>{isFaculty ? 'Faculty registration' : 'Student registration'}</h2>
              <p>Fill in your details to create an account.</p>
            </header>

            {error && (
              <div className="login-error" role="alert">
                {error}
              </div>
            )}

            <form onSubmit={handleSubmit}>
              <div className="login-field">
                <label htmlFor="full_name">Full name</label>
                <input
                  id="full_name"
                  name="full_name"
                  value={form.full_name}
                  onChange={handleChange}
                  required
                  autoComplete="name"
                  placeholder="Juan Dela Cruz"
                />
              </div>

              {isFaculty ? (
                <div className="login-field">
                  <label htmlFor="department">Department</label>
                  <input
                    id="department"
                    name="department"
                    value={form.department}
                    onChange={handleChange}
                    required
                    placeholder="IT Department"
                  />
                </div>
              ) : (
                <div className="login-row">
                  <div className="login-field">
                    <label htmlFor="student_id">Student ID</label>
                    <input
                      id="student_id"
                      name="student_id"
                      value={form.student_id}
                      onChange={handleChange}
                      required
                      placeholder="2023300123"
                    />
                  </div>
                  <div className="login-field">
                    <label htmlFor="department">Section / Department</label>
                    <input
                      id="department"
                      name="department"
                      value={form.department}
                      onChange={handleChange}
                    />
                  </div>
                </div>
              )}

              <div className="login-field">
                <label htmlFor="email">Email</label>
                <input
                  id="email"
                  type="email"
                  name="email"
                  value={form.email}
                  onChange={handleChange}
                  required
                  autoComplete="email"
                  placeholder={isFaculty ? 'faculty@ustp.edu.ph' : 'student@ustp.edu.ph'}
                />
              </div>

              <div className="login-field">
                <label htmlFor="password">Password</label>
                <div className="login-password">
                  <input
                    id="password"
                    type={showPassword ? 'text' : 'password'}
                    name="password"
                    value={form.password}
                    onChange={handleChange}
                    required
                    minLength={6}
                    autoComplete="new-password"
                    placeholder="Create a password"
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
                <p className="login-hint">At least 6 characters.</p>
              </div>

              <button type="submit" className="login-submit" disabled={submitting}>
                {submitting && <span className="login-spinner" aria-hidden="true" />}
                {submitting ? 'Creating account…' : 'Create account'}
              </button>
            </form>

            <p className="login-footer">
              Already registered? <Link to="/login">Sign in</Link>
            </p>
          </div>
        </section>
      </main>
    </>
  );
}
