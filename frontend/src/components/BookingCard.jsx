import StatusBadge from './StatusBadge';

export default function BookingCard({ booking, onCancel }) {
  return (
    <div className="card">
      <div style={{ display: 'flex', justifyContent: 'space-between', marginBottom: '0.5rem' }}>
        <strong>{booking.slot_date} ({booking.start_time.slice(0, 5)} – {booking.end_time.slice(0, 5)})</strong>
        <StatusBadge status={booking.status} />
      </div>
      <p style={{ fontSize: '0.9rem', marginBottom: '0.3rem' }}>
        <strong>Faculty:</strong> {booking.faculty_name} ({booking.location})
      </p>
      <p style={{ fontSize: '0.9rem', marginBottom: '0.5rem' }}>
        <strong>Purpose:</strong> {booking.purpose}
      </p>
      {booking.faculty_remarks && (
        <p style={{ fontSize: '0.85rem', background: '#f1f5f9', padding: '0.5rem', borderRadius: '6px', marginBottom: '0.6rem' }}>
          <strong>Faculty Remarks:</strong> {booking.faculty_remarks}
        </p>
      )}
      {booking.status === 'pending' && onCancel && (
        <button onClick={() => onCancel(booking.id)} className="btn btn-danger">
          Cancel Request
        </button>
      )}
    </div>
  );
}