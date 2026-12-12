import { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import { apiRequest } from '../../api';
import Navbar from '../../components/Navbar';
import BookingCard from '../../components/BookingCard';
import Loading from '../../components/Loading';

const styles = `
.mb-page {
  --mb-ink: #12233f;
  --mb-ink-soft: #1c3459;
  --mb-gold: #e3a82b;
  --mb-text: #1f2937;
  --mb-muted: #5b6676;
  --mb-bg: #f4f6f9;

  position: fixed;
  inset: 0;
  z-index: 1;
  overflow-y: auto;
  background: var(--mb-bg);
  color: var(--mb-text);
  font-family: 'Public Sans', system-ui, -apple-system, 'Segoe UI', sans-serif;
  text-align: left;
}

.mb-page,
.mb-page * {
  box-sizing: border-box;
}

.mb-main {
  max-width: 1200px;
  margin: 0 auto;
  padding: 1.75rem 1.5rem 3rem;
}

.mb-head {
  margin-bottom: 1.5rem;
  padding-left: 1rem;
  border-left: 4px solid var(--mb-gold);
}

.mb-head h2 {
  margin: 0 0 0.3rem;
  font-size: 1.65rem;
  font-weight: 600;
  letter-spacing: -0.02em;
  color: var(--mb-ink);
}

.mb-head p {
  margin: 0;
  color: var(--mb-muted);
  font-size: 0.95rem;
}

.mb-alert {
  border-radius: 0.5rem;
  padding: 0.75rem 1rem;
  font-size: 0.9rem;
  margin-bottom: 1.25rem;
}

.mb-success {
  background: #ecfdf3;
  border: 1px solid #a6f4c5;
  color: #05603a;
}

.mb-error {
  background: #fef3f2;
  border: 1px solid #fda29b;
  color: #b42318;
}

.mb-grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(min(100%, 340px), 1fr));
  gap: 1rem;
  align-items: start;
}

.mb-grid > * {
  margin: 0;
}

.mb-empty {
  background: #fff;
  border: 1px dashed #b7bfcb;
  border-radius: 0.75rem;
  padding: 2.5rem 1.5rem;
  text-align: center;
}

.mb-empty p {
  margin: 0 0 1rem;
  color: var(--mb-muted);
}

.mb-cta {
  display: inline-block;
  padding: 0.75rem 1.3rem;
  border-radius: 0.5rem;
  background: var(--mb-ink);
  color: #fff;
  font-weight: 600;
  font-size: 0.95rem;
  text-decoration: none;
  transition: background 0.15s;
}

.mb-cta:hover {
  background: var(--mb-ink-soft);
}

.mb-cta:focus-visible {
  outline: 3px solid rgba(227, 168, 43, 0.6);
  outline-offset: 2px;
}

@media (max-width: 768px) {
  .mb-main {
    padding: 1rem 1rem 6rem;
  }

  .mb-head h2 {
    font-size: 1.35rem;
  }
}

@media (prefers-reduced-motion: reduce) {
  .mb-cta { transition: none; }
}
`;

export default function MyBookings() {
  const [bookings, setBookings] = useState([]);
  const [loading, setLoading] = useState(true);
  const [message, setMessage] = useState('');
  const [error, setError] = useState('');

  const loadBookings = () => {
    setLoading(true);
    apiRequest('bookings.php')
      .then((data) => setBookings(data.bookings || []))
      .catch((err) => setError(err.message))
      .finally(() => setLoading(false));
  };

  useEffect(() => {
    loadBookings();
  }, []);

  const handleCancel = async (bookingId) => {
    if (!window.confirm('Cancel this consultation booking? The slot will reopen for other students.')) return;
    setMessage('');
    setError('');
    try {
      await apiRequest('booking_status.php', {
        method: 'POST',
        body: JSON.stringify({ booking_id: bookingId, status: 'cancelled' }),
      });
      setMessage('Booking cancelled and slot reopened.');
      loadBookings();
    } catch (err) {
      setError(err.message);
    }
  };

  return (
    <>
      <style>{styles}</style>
      <div className="mb-page">
        <Navbar />
        <main className="mb-main">
          <header className="mb-head">
            <h2>My consultation bookings</h2>
            <p>Track your appointments and cancel the ones you can no longer attend.</p>
          </header>

          {message && (
            <div className="mb-alert mb-success" role="status">
              {message}
            </div>
          )}
          {error && (
            <div className="mb-alert mb-error" role="alert">
              {error}
            </div>
          )}

          {loading ? (
            <Loading />
          ) : bookings.length === 0 ? (
            <div className="mb-empty">
              <p>You have no bookings yet.</p>
              <Link to="/student/slots" className="mb-cta">Browse available slots</Link>
            </div>
          ) : (
            <div className="mb-grid">
              {bookings.map((b) => (
                <BookingCard key={b.id} booking={b} onCancel={handleCancel} />
              ))}
            </div>
          )}
        </main>
      </div>
    </>
  );
}