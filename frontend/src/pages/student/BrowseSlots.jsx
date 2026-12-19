import { useEffect, useState } from 'react';
import { apiRequest } from '../../api';
import Navbar from '../../components/Navbar';
import SlotCard from '../../components/SlotCard';
import Loading from '../../components/Loading';

const styles = `
.bs-page {
  --bs-ink: #12233f;
  --bs-gold: #e3a82b;
  --bs-text: #1f2937;
  --bs-muted: #5b6676;
  --bs-line: #d5dae2;
  --bs-bg: #f4f6f9;

  position: fixed;
  inset: 0;
  z-index: 1;
  overflow-y: auto;
  background: var(--bs-bg);
  color: var(--bs-text);
  font-family: 'Public Sans', system-ui, -apple-system, 'Segoe UI', sans-serif;
  text-align: left;
}

.bs-page,
.bs-page * {
  box-sizing: border-box;
}

.bs-main {
  max-width: 1200px;
  margin: 0 auto;
  padding: 1.75rem 1.5rem 3rem;
}

.bs-head {
  margin-bottom: 1.5rem;
  padding-left: 1rem;
  border-left: 4px solid var(--bs-gold);
}

.bs-head h2 {
  margin: 0 0 0.3rem;
  font-size: 1.65rem;
  font-weight: 600;
  letter-spacing: -0.02em;
  color: var(--bs-ink);
}

.bs-head p {
  margin: 0;
  color: var(--bs-muted);
  font-size: 0.95rem;
}

.bs-head strong {
  color: var(--bs-ink);
}

.bs-error {
  background: #fef3f2;
  border: 1px solid #fda29b;
  color: #b42318;
  border-radius: 0.5rem;
  padding: 0.75rem 1rem;
  font-size: 0.9rem;
  margin-bottom: 1.25rem;
}

.bs-grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(min(100%, 320px), 1fr));
  gap: 1rem;
  align-items: start;
}

.bs-grid > * {
  margin: 0;
}

.bs-empty {
  background: #fff;
  border: 1px dashed #b7bfcb;
  border-radius: 0.75rem;
  padding: 2.5rem 1.5rem;
  text-align: center;
}

.bs-empty h3 {
  margin: 0 0 0.35rem;
  font-size: 1.05rem;
  font-weight: 600;
  color: var(--bs-ink);
}

.bs-empty p {
  margin: 0;
  color: var(--bs-muted);
  font-size: 0.9rem;
}

@media (max-width: 768px) {
  .bs-main {
    padding: 1rem 1rem 6rem;
  }

  .bs-head h2 {
    font-size: 1.35rem;
  }
}
`;

export default function BrowseSlots() {
  const [slots, setSlots] = useState([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');

  useEffect(() => {
    apiRequest('slots.php')
      .then((data) => setSlots(data.slots || []))
      .catch((err) => setError(err.message))
      .finally(() => setLoading(false));
  }, []);

  return (
    <>
      <style>{styles}</style>
      <div className="bs-page">
        <Navbar />
        <main className="bs-main">
          <header className="bs-head">
            <h2>Faculty consultation slots</h2>
            <p>
              Each slot is reserved exclusively for <strong>one student</strong>.
            </p>
          </header>

          {error && (
            <div className="bs-error" role="alert">
              {error}
            </div>
          )}

          {loading ? (
            <Loading text="Loading consultation slots..." />
          ) : slots.length === 0 ? (
            <div className="bs-empty">
              <h3>No consultation slots posted yet</h3>
              <p>
                The faculty member must first add a schedule in the Faculty Portal so that you can book.
              </p>
            </div>
          ) : (
            <div className="bs-grid">
              {slots.map((slot) => (
                <SlotCard key={slot.id} slot={slot} />
              ))}
            </div>
          )}
        </main>
      </div>
    </>
  );
}