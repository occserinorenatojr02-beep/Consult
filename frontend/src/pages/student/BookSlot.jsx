import { useEffect, useState } from 'react';
import { Link, useNavigate, useParams } from 'react-router-dom';
import { apiRequest } from '../../api';
import Navbar from '../../components/Navbar';
import Loading from '../../components/Loading';

const styles = `
.bk-page {
  --bk-ink: #12233f;
  --bk-ink-soft: #1c3459;
  --bk-gold: #e3a82b;
  --bk-text: #1f2937;
  --bk-muted: #5b6676;
  --bk-line: #d5dae2;
  --bk-bg: #f4f6f9;

  position: fixed;
  inset: 0;
  z-index: 1;
  overflow-y: auto;
  background: var(--bk-bg);
  color: var(--bk-text);
  font-family: 'Public Sans', system-ui, -apple-system, 'Segoe UI', sans-serif;
  text-align: left;
}

.bk-page,
.bk-page * {
  box-sizing: border-box;
}

.bk-main {
  max-width: 1000px;
  margin: 0 auto;
  padding: 1.75rem 1.5rem 3rem;
}

.bk-back {
  display: inline-block;
  margin-bottom: 1rem;
  color: var(--bk-ink);
  font-weight: 600;
  font-size: 0.9rem;
  text-decoration: underline;
  text-underline-offset: 3px;
}

.bk-back:hover {
  color: var(--bk-ink-soft);
}

.bk-title {
  margin: 0 0 1.5rem;
  padding-left: 1rem;
  border-left: 4px solid var(--bk-gold);
  font-size: 1.65rem;
  font-weight: 600;
  letter-spacing: -0.02em;
  color: var(--bk-ink);
}

.bk-layout {
  display: grid;
  grid-template-columns: 5fr 6fr;
  gap: 1.25rem;
  align-items: start;
}

.bk-card {
  background: #fff;
  border: 1px solid var(--bk-line);
  border-radius: 0.875rem;
  padding: 1.75rem;
  box-shadow: 0 8px 28px rgba(18, 35, 63, 0.06);
}

.bk-card h3 {
  margin: 0 0 1.1rem;
  font-size: 1.05rem;
  font-weight: 600;
  color: var(--bk-ink);
}

.bk-details {
  margin: 0;
  display: grid;
  gap: 1rem;
}

.bk-details dt {
  font-size: 0.82rem;
  color: var(--bk-muted);
  margin-bottom: 0.15rem;
}

.bk-details dd {
  margin: 0;
  font-weight: 500;
  color: var(--bk-text);
}

.bk-error {
  background: #fef3f2;
  border: 1px solid #fda29b;
  color: #b42318;
  border-radius: 0.5rem;
  padding: 0.7rem 0.9rem;
  font-size: 0.88rem;
  margin-bottom: 1.1rem;
}

.bk-notice {
  background: #fffaeb;
  border: 1px solid #fedf89;
  color: #93370d;
  border-radius: 0.5rem;
  padding: 0.7rem 0.9rem;
  font-size: 0.88rem;
  margin-bottom: 1.1rem;
}

.bk-field label {
  display: block;
  font-size: 0.88rem;
  font-weight: 500;
  margin-bottom: 0.4rem;
}

.bk-field textarea {
  width: 100%;
  min-height: 9rem;
  padding: 0.75rem 0.85rem;
  font: inherit;
  font-size: 0.95rem;
  line-height: 1.5;
  color: var(--bk-text);
  background: #fff;
  border: 1px solid var(--bk-line);
  border-radius: 0.5rem;
  resize: vertical;
  transition: border-color 0.15s, box-shadow 0.15s;
}

.bk-field textarea::placeholder {
  color: #9aa3b0;
}

.bk-field textarea:hover {
  border-color: #b7bfcb;
}

.bk-field textarea:focus {
  outline: none;
  border-color: var(--bk-ink);
  box-shadow: 0 0 0 3px rgba(227, 168, 43, 0.35);
}

.bk-submit {
  width: 100%;
  height: 2.9rem;
  margin-top: 1.1rem;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 0.6rem;
  font: inherit;
  font-weight: 600;
  font-size: 0.95rem;
  color: #fff;
  background: var(--bk-ink);
  border: 0;
  border-radius: 0.5rem;
  cursor: pointer;
  transition: background 0.15s;
}

.bk-submit:hover:not(:disabled) {
  background: var(--bk-ink-soft);
}

.bk-submit:focus-visible {
  outline: 3px solid rgba(227, 168, 43, 0.6);
  outline-offset: 2px;
}

.bk-submit:disabled {
  opacity: 0.6;
  cursor: not-allowed;
}

.bk-spinner {
  width: 1rem;
  height: 1rem;
  border: 2px solid rgba(255, 255, 255, 0.4);
  border-top-color: #fff;
  border-radius: 50%;
  animation: bk-spin 0.7s linear infinite;
}

@keyframes bk-spin {
  to { transform: rotate(360deg); }
}

@media (max-width: 820px) {
  .bk-main {
    padding: 1rem 1rem 6rem;
  }

  .bk-layout {
    grid-template-columns: 1fr;
  }

  .bk-title {
    font-size: 1.35rem;
  }

  .bk-card {
    padding: 1.35rem;
  }
}

@media (prefers-reduced-motion: reduce) {
  .bk-spinner { animation-duration: 1.6s; }
  .bk-field textarea,
  .bk-submit { transition: none; }
}
`;

// "14:00:00" -> "2:00 PM" (fallback kung wala ang *_label gikan sa API)
const to12Hour = (t) => {
  if (!t) return '';
  const [h, m] = t.split(':').map(Number);
  return `${h % 12 || 12}:${String(m).padStart(2, '0')} ${h >= 12 ? 'PM' : 'AM'}`;
};

export default function BookSlot() {
  const { slotId } = useParams();
  const navigate = useNavigate();
  const [slot, setSlot] = useState(null);
  const [purpose, setPurpose] = useState('');
  const [error, setError] = useState('');
  const [loading, setLoading] = useState(true);
  const [submitting, setSubmitting] = useState(false);

  useEffect(() => {
    apiRequest('slots.php')
      .then((data) => {
        const found = (data.slots || []).find((s) => String(s.id) === String(slotId));
        setSlot(found || null);
      })
      .finally(() => setLoading(false));
  }, [slotId]);

  const handleBook = async (e) => {
    e.preventDefault();
    setError('');
    setSubmitting(true);
    try {
      await apiRequest('bookings.php', {
        method: 'POST',
        body: JSON.stringify({ slot_id: Number(slotId), purpose }),
      });
      navigate('/student/bookings');
    } catch (err) {
      setError(err.message);
    } finally {
      setSubmitting(false);
    }
  };

  const unavailable = slot && slot.status !== 'available';

  return (
    <>
      <style>{styles}</style>
      <div className="bk-page">
        <Navbar />
        <main className="bk-main">
          <Link to="/student/slots" className="bk-back">Back to slots</Link>

          {loading ? (
            <Loading />
          ) : !slot ? (
            <div className="bk-error" role="alert">Slot not found.</div>
          ) : (
            <>
              <h2 className="bk-title">Confirm 1-on-1 consultation booking</h2>

              <div className="bk-layout">
                <section className="bk-card" aria-label="Slot details">
                  <h3>Slot details</h3>
                  <dl className="bk-details">
                    <div>
                      <dt>Faculty</dt>
                      <dd>{slot.faculty_name}</dd>
                    </div>
                    <div>
                      <dt>Date</dt>
                      <dd>{slot.slot_date}</dd>
                    </div>
                    <div>
                      <dt>Time</dt>
                      <dd>
                        {slot.start_time_label || to12Hour(slot.start_time)} –{' '}
                        {slot.end_time_label || to12Hour(slot.end_time)}
                      </dd>
                    </div>
                    <div>
                      <dt>Location</dt>
                      <dd>{slot.location}</dd>
                    </div>
                  </dl>
                </section>

                <section className="bk-card" aria-label="Booking form">
                  <h3>Reason for consultation</h3>

                  {unavailable && (
                    <div className="bk-notice" role="status">
                      This slot is no longer available. Go back and pick another one.
                    </div>
                  )}

                  {error && (
                    <div className="bk-error" role="alert">
                      {error}
                    </div>
                  )}

                  <form onSubmit={handleBook}>
                    <div className="bk-field">
                      <label htmlFor="purpose">Consultation topic / purpose</label>
                      <textarea
                        id="purpose"
                        required
                        value={purpose}
                        onChange={(e) => setPurpose(e.target.value)}
                        placeholder="Describe your capstone question, grade inquiry, or topic..."
                      />
                    </div>
                    <button
                      type="submit"
                      className="bk-submit"
                      disabled={submitting || unavailable}
                    >
                      {submitting && <span className="bk-spinner" aria-hidden="true" />}
                      {submitting ? 'Reserving slot…' : 'Confirm exclusive booking'}
                    </button>
                  </form>
                </section>
              </div>
            </>
          )}
        </main>
      </div>
    </>
  );
}