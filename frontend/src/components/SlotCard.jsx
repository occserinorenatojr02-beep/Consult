import { Link } from 'react-router-dom';
import StatusBadge from './StatusBadge';

export default function SlotCard({ slot }) {
  const isAvailable = slot.status === 'available';

  return (
    <div className="card">
      <div style={{ display: 'flex', justifyContent: 'space-between', marginBottom: '0.5rem' }}>
        <strong>{slot.slot_date}</strong>
        <StatusBadge status={slot.status} />
      </div>
      <p style={{ fontSize: '0.95rem', marginBottom: '0.35rem' }}>
        {slot.start_time.slice(0, 5)} – {slot.end_time.slice(0, 5)}
      </p>
      <p style={{ fontSize: '0.85rem', color: '#64748b', marginBottom: '0.35rem' }}>
        Faculty: {slot.faculty_name}
      </p>
      <p style={{ fontSize: '0.85rem', color: '#64748b', marginBottom: '0.85rem' }}>
        Location: {slot.location}
      </p>
      {isAvailable ? (
        <Link to={`/student/book/${slot.id}`} className="btn btn-primary">
          Book Exclusive Slot (1:1)
        </Link>
      ) : (
        <span style={{ fontSize: '0.8rem', color: '#dc2626', fontWeight: 600 }}>
          Reserved (1 slot = 1 student)
        </span>
      )}
    </div>
  );
}