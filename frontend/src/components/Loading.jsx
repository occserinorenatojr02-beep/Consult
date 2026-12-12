export default function Loading({ text = 'Loading...' }) {
  return (
    <div style={{ textAlign: 'center', padding: '2.5rem', color: '#64748b' }}>
      {text}
    </div>
  );
}