import { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import { apiRequest } from '../../api';
import { useAuth } from '../../context/AuthContext';
import Navbar from '../../components/Navbar';
import BookingCard from '../../components/BookingCard';
import Loading from '../../components/Loading';

const styles = `
.sd-page {
  --sd-ink: #12233f;
  --sd-ink-soft: #1c3459;
  --sd-gold: #e3a82b;
  --sd-text: #1f2937;
  --sd-muted: #5b6676;
  --sd-line: #d5dae2;
  --sd-bg: #f4f6f9;

  position: fixed;
  inset: 0;
  z-index: 1;
  overflow-y: auto;
  background: var(--sd-bg);
  color: var(--sd-text);
  font-family: 'Public Sans', system-ui, -apple-system, 'Segoe UI', sans-serif;
  text-align: left;
}

.sd-page,
.sd-page * {
  box-sizing: border-box;
}

.sd-main {
  max-width: 1200px;
  margin: 0 auto;
  padding: 1.75rem 1.5rem 3rem;
}

/* Welcome banner */
.sd-hero {
  display: flex;
  align-items: center;
  justify-content: space-between;
  flex-wrap: wrap;
  gap: 1.25rem;
  padding: 1.75rem 2rem;
  border-radius: 0.875rem;
  border-left: 4px solid var(--sd-gold);
  background: linear-gradient(160deg, var(--sd-ink) 0%, var(--sd-ink-soft) 100%);
  color: #fff;
}

.sd-hero h2 {
  margin: 0 0 0.35rem;
  font-size: 1.65rem;
  font-weight: 600;
  letter-spacing: -0.02em;
  color: #fff;
}

.sd-hero p {
  margin: 0;
  color: rgba(255, 255, 255, 0.78);
  font-size: 0.97rem;
}

.sd-cta {
  display: inline-block;
  padding: 0.8rem 1.35rem;
  border-radius: 0.5rem;
  background: var(--sd-gold);
  color: var(--sd-ink);
  font-weight: 600;
  font-size: 0.95rem;
  text-decoration: none;
  transition: background 0.15s;
}

.sd-cta:hover {
  background: #d49a1f;
}

.sd-cta:focus-visible {
  outline: 3px solid rgba(255, 255, 255, 0.7);
  outline-offset: 2px;
}

/* Stats */
.sd-stats {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(160px, 1fr));
  gap: 1rem;
  margin-top: 1rem;
}

.sd-stat {
  background: #fff;
  border: 1px solid var(--sd-line);
  border-radius: 0.75rem;
  padding: 1rem 1.25rem;
}

.sd-stat strong {
  display: block;
  font-size: 1.75rem;
  font-weight: 600;
  line-height: 1.1;
  color: var(--sd-ink);
}

.sd-stat span {
  display: block;
  margin-top: 0.3rem;
  font-size: 0.86rem;
  color: var(--sd-muted);
}

/* Bookings */
.sd-section-head {
  display: flex;
  align-items: baseline;
  justify-content: space-between;
  gap: 1rem;
  margin: 2rem 0 1rem;
}

.sd-section-head h3 {
  margin: 0;
  font-size: 1.15rem;
  font-weight: 600;
  color: var(--sd-ink);
}

.sd-link {
  color: var(--sd-ink);
  font-weight: 600;
  font-size: 0.9rem;
  text-decoration: underline;
  text-underline-offset: 3px;
}

.sd-link:hover {
  color: var(--sd-ink-soft);
}

.sd-grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(min(100%, 340px), 1fr));
  gap: 1rem;
  align-items: start;
}

.sd-grid > * {
  margin: 0;
}

.sd-empty {
  background: #fff;
  border: 1px dashed #b7bfcb;
  border-radius: 0.75rem;
  padding: 2.25rem 1.5rem;
  text-align: center;
}

.sd-empty p {
  margin: 0 0 1rem;
  color: var(--sd-muted);
}

.sd-empty .sd-cta {
  background: var(--sd-ink);
  color: #fff;
}

.sd-empty .sd-cta:hover {
  background: var(--sd-ink-soft);
}

@media (max-width: 768px) {
  .sd-main {
    padding: 1rem 1rem 6rem;
  }

  .sd-hero {
    padding: 1.25rem;
  }

  .sd-hero h2 {
    font-size: 1.35rem;
  }

  .sd-hero .sd-cta {
    width: 100%;
    text-align: center;
  }
}

@media (prefers-reduced-motion: reduce) {
  .sd-cta { transition: none; }
}
`;

const INACTIVE = ['completed', 'cancelled', 'canceled', 'declined', 'rejected'];

export default function StudentDashboard() {
  const { user } = useAuth();
  const [bookings, setBookings] = useState([]);
  const [openCount, setOpenCount] = useState(0);
  const [loading, setLoading] = useState(true);

  useEffect(() => {
    Promise.all([
      apiRequest('bookings.php'),
      apiRequest('slots.php?available=1'),
    ])
      .then(([bRes, sRes]) => {
        setBookings(bRes.bookings || []);
        setOpenCount((sRes.slots || []).length);
      })
      .finally(() => setLoading(false));
  }, []);

  const status = (b) => String(b.status || '').toLowerCase();
  const completedCount = bookings.filter((b) => status(b) === 'completed').length;
  const activeCount = bookings.filter((b) => !INACTIVE.includes(status(b))).length;
  const stat = (n) => (loading ? '–' : n);

  return (
    <>
      <style>{styles}</style>
      <div className="sd-page">
        <Navbar />
        <main className="sd-main">
          <section className="sd-hero">
            <div>
              <h2>Welcome, {user?.full_name}</h2>
              <p>
                {openCount === 0
                  ? 'No open 1-on-1 consultation slots right now. Check back soon.'
                  : `${openCount} open 1-on-1 consultation slot${openCount === 1 ? '' : 's'} available right now.`}
              </p>
            </div>
            <Link to="/student/slots" className="sd-cta">Browse available slots</Link>
          </section>

          <section className="sd-stats" aria-label="Summary">
            <div className="sd-stat">
              <strong>{stat(openCount)}</strong>
              <span>Open slots</span>
            </div>
            <div className="sd-stat">
              <strong>{stat(activeCount)}</strong>
              <span>Active bookings</span>
            </div>
            <div className="sd-stat">
              <strong>{stat(completedCount)}</strong>
              <span>Completed consultations</span>
            </div>
          </section>

          <div className="sd-section-head">
            <h3>Recent consultation bookings</h3>
            {bookings.length > 0 && (
              <Link to="/student/bookings" className="sd-link">View all bookings</Link>
            )}
          </div>

          {loading ? (
            <Loading />
          ) : bookings.length === 0 ? (
            <div className="sd-empty">
              <p>You have no consultation bookings yet.</p>
              <Link to="/student/slots" className="sd-cta">Find a slot</Link>
            </div>
          ) : (
            <div className="sd-grid">
              {bookings.slice(0, 3).map((b) => (
                <BookingCard key={b.id} booking={b} />
              ))}
            </div>
          )}
        </main>
      </div>
    </>
  );
}