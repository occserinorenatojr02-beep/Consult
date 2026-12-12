import { HashRouter, Navigate, Route, Routes } from 'react-router-dom';
import { AuthProvider } from './context/AuthContext';
import ProtectedRoute from './components/ProtectedRoute';
import Login from './pages/Login';
import Register from './pages/Register';
import StudentDashboard from './pages/student/StudentDashboard';
import BrowseSlots from './pages/student/BrowseSlots';
import BookSlot from './pages/student/BookSlot';
import MyBookings from './pages/student/MyBookings';

export default function App() {
  return (
    <AuthProvider>
      <HashRouter>
        <Routes>
          <Route path="/login" element={<Login />} />
          <Route path="/register" element={<Register />} />
          <Route
            path="/student/dashboard"
            element={<ProtectedRoute><StudentDashboard /></ProtectedRoute>}
          />
          <Route
            path="/student/slots"
            element={<ProtectedRoute><BrowseSlots /></ProtectedRoute>}
          />
          <Route
            path="/student/book/:slotId"
            element={<ProtectedRoute><BookSlot /></ProtectedRoute>}
          />
          <Route
            path="/student/bookings"
            element={<ProtectedRoute><MyBookings /></ProtectedRoute>}
          />
          <Route path="*" element={<Navigate to="/login" replace />} />
        </Routes>
      </HashRouter>
    </AuthProvider>
  );
}