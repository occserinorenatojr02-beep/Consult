import { NavLink, useNavigate } from 'react-router-dom';
import { useAuth } from '../context/AuthContext';

const styles = `
@import url('https://fonts.googleapis.com/css2?family=Public+Sans:wght@400;500;600;700&display=swap');

:root {
  --nb-w: 250px;
}

/* Ang matag page kay position: fixed; inset: 0, so i-offset ang left sa gilapdon sa sidebar */
.sd-page,
.mb-page,
.bk-page,
.bs-page {
  left: var(--nb-w) !important;
}

.nb-side {
  --nb-ink: #12233f;
  --nb-ink-soft: #1c3459;
  --nb-gold: #e3a82b;
  --nb-line: #d5dae2;
  --nb-muted: #5b6676;

  position: fixed;
  top: 0;
  left: 0;
  bottom: 0;
  width: var(--nb-w);
  z-index: 50;
  display: flex;
  flex-direction: column;
  background: var(--nb-ink);
  color: #fff;
  font-family: 'Public Sans', system-ui, -apple-system, 'Segoe UI', sans-serif;
  text-align: left;
  box-shadow: 2px 0 10px rgba(18, 35, 63, 0.18);
}

.nb-side,
.nb-side * {
  box-sizing: border-box;
}

/* Brand */
.nb-brand {
  display: flex;
  align-items: center;
  gap: 0.75rem;
  padding: 1.25rem 1.25rem 1.1rem;
  border-bottom: 1px solid rgba(255, 255, 255, 0.1);
}

.nb-logo {
  width: 2.25rem;
  height: 2.25rem;
  flex-shrink: 0;
  border-radius: 0.55rem;
  background: var(--nb-gold);
  color: var(--nb-ink);
  font-weight: 700;
  font-size: 0.9rem;
  display: grid;
  place-items: center;
}

.nb-title {
  display: block;
  font-weight: 600;
  font-size: 1.02rem;
  letter-spacing: -0.01em;
  line-height: 1.2;
}

.nb-sub {
  display: none;
  font-size: 0.78rem;
  color: rgba(255, 255, 255, 0.7);
  line-height: 1.2;
}

/* Links */
.nb-nav {
  flex: 1;
  display: flex;
  flex-direction: column;
  gap: 0.25rem;
  padding: 1rem 0.75rem;
  overflow-y: auto;
}

.nb-tab {
  display: flex;
  align-items: center;
  gap: 0.75rem;
  padding: 0.75rem 0.9rem;
  color: rgba(255, 255, 255, 0.72);
  font-size: 0.93rem;
  font-weight: 500;
  text-decoration: none;
  border-left: 3px solid transparent;
  border-radius: 0.5rem;
  transition: color 0.15s, background 0.15s;
}

.nb-tab:hover {
  color: #fff;
  background: rgba(255, 255, 255, 0.07);
}

.nb-tab.active {
  color: #fff;
  background: var(--nb-ink-soft);
  border-left-color: var(--nb-gold);
}

.nb-tab:focus-visible {
  outline: 2px solid var(--nb-gold);
  outline-offset: -2px;
}

.nb-tab svg {
  flex-shrink: 0;
}

/* Logout area (bottom, left-aligned) */
.nb-user {
  padding: 1rem 1.25rem 1.25rem;
  border-top: 1px solid rgba(255, 255, 255, 0.1);
  display: flex;
  justify-content: flex-start;
}

.nb-logout {
  font: inherit;
  font-size: 0.85rem;
  font-weight: 500;
  color: #fff;
  background: transparent;
  border: 1px solid rgba(255, 255, 255, 0.4);
  border-radius: 0.5rem;
  padding: 0.55rem 1.1rem;
  width: auto;
  cursor: pointer;
  transition: background 0.15s, border-color 0.15s;
}

.nb-logout:hover {
  background: rgba(255, 255, 255, 0.1);
  border-color: #fff;
}

.nb-logout:focus-visible {
  outline: 2px solid var(--nb-gold);
  outline-offset: 2px;
}

/* Mobile: compact top bar, tabs move to the bottom */
@media (max-width: 768px) {
  .sd-page,
  .mb-page,
  .bk-page,
  .bs-page {
    left: 0 !important;
    top: 56px !important;
  }

  .nb-side {
    bottom: auto;
    right: 0;
    width: 100%;
    height: 56px;
    flex-direction: row;
    align-items: center;
    justify-content: space-between;
    padding: 0 1rem;
    box-shadow: 0 2px 10px rgba(18, 35, 63, 0.18);
  }

  .nb-brand {
    padding: 0;
    border-bottom: 0;
  }

  .nb-logo {
    display: none;
  }

  .nb-sub {
    display: block;
  }

  .nb-title {
    font-size: 0.98rem;
  }

  .nb-user {
    padding: 0;
    border-top: 0;
  }

  .nb-logout {
    padding: 0.45rem 0.9rem;
  }

  .nb-nav {
    position: fixed;
    left: 0;
    right: 0;
    bottom: 0;
    flex: none;
    gap: 0;
    padding: 0;
    padding-bottom: env(safe-area-inset-bottom, 0px);
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    background: #fff;
    border-top: 1px solid var(--nb-line);
    box-shadow: 0 -2px 12px rgba(18, 35, 63, 0.08);
  }

  .nb-tab {
    flex-direction: column;
    justify-content: center;
    gap: 0.25rem;
    padding: 0.65rem 0.25rem 0.55rem;
    color: var(--nb-muted);
    font-size: 0.72rem;
    border-left: 0;
    border-top: 3px solid transparent;
    border-radius: 0;
  }

  .nb-tab:hover {
    color: var(--nb-ink);
    background: #f4f6f9;
  }

  .nb-tab.active {
    color: var(--nb-ink);
    background: #eef2f8;
    border-top-color: var(--nb-gold);
  }

  .nb-tab:focus-visible {
    outline-color: var(--nb-ink);
  }
}

@media (prefers-reduced-motion: reduce) {
  .nb-tab,
  .nb-logout {
    transition: none;
  }
}
`;

const tabs = [
  {
    to: '/student/dashboard',
    label: 'Dashboard',
    icon: <path d="M3 9.5L12 3l9 6.5V20a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1V9.5z" />,
  },
  {
    to: '/student/slots',
    label: 'Browse Slots',
    icon: (
      <>
        <rect x="3" y="4" width="18" height="18" rx="2" ry="2" />
        <line x1="16" y1="2" x2="16" y2="6" />
        <line x1="8" y1="2" x2="8" y2="6" />
        <line x1="3" y1="10" x2="21" y2="10" />
      </>
    ),
  },
  {
    to: '/student/bookings',
    label: 'My Bookings',
    icon: (
      <>
        <path d="M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2" />
        <rect x="9" y="3" width="6" height="4" rx="1" />
        <path d="M9 12h6" />
        <path d="M9 16h6" />
      </>
    ),
  },
];

export default function Navbar() {
  const { user, logout } = useAuth();
  const navigate = useNavigate();

  const handleLogout = async () => {
    await logout();
    navigate('/login');
  };

  if (!user) return null;

  return (
    <>
      <style>{styles}</style>

      <aside className="nb-side">
        <div className="nb-brand">
          <div className="nb-logo" aria-hidden="true">IT</div>
          <div>
            <span className="nb-title">IT304 Consultation</span>
            <small className="nb-sub">{user.full_name}</small>
          </div>
        </div>

        <nav className="nb-nav" aria-label="Main navigation">
          {tabs.map((tab) => (
            <NavLink
              key={tab.to}
              to={tab.to}
              className={({ isActive }) => `nb-tab ${isActive ? 'active' : ''}`}
            >
              <svg
                width="20"
                height="20"
                viewBox="0 0 24 24"
                fill="none"
                stroke="currentColor"
                strokeWidth="2"
                strokeLinecap="round"
                strokeLinejoin="round"
                aria-hidden="true"
              >
                {tab.icon}
              </svg>
              <span>{tab.label}</span>
            </NavLink>
          ))}
        </nav>

        <div className="nb-user">
          <button type="button" onClick={handleLogout} className="nb-logout">
            Logout
          </button>
        </div>
      </aside>
    </>
  );
}