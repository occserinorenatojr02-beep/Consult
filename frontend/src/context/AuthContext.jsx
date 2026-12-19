import { createContext, useContext, useEffect, useState } from 'react';
import { apiRequest } from '../api';

const AuthContext = createContext(null);

export function AuthProvider({ children }) {
  const [user, setUser] = useState(null);
  const [loading, setLoading] = useState(true);

  // Student ra ang gi-treat nga "naka-login" sa React side.
  // Ang faculty naay sarili nga PHP pages (faculty/*.php) nga mogamit sa samang session.
  const checkSession = async () => {
    try {
      const data = await apiRequest('me.php');
      if (data.authenticated && data.user?.role === 'student') {
        setUser(data.user);
      } else {
        setUser(null);
      }
    } catch {
      setUser(null);
    } finally {
      setLoading(false);
    }
  };

  useEffect(() => {
    checkSession();
  }, []);

  const login = async (email, password) => {
    const data = await apiRequest('login.php', {
      method: 'POST',
      body: JSON.stringify({ email, password }),
    });
    // Faculty: ang session naa na sa server, ang Login page mo-redirect sa PHP dashboard.
    // Ayaw i-set sa React state aron dili makasulod sa student pages.
    if (data.user.role === 'student') {
      setUser(data.user);
    }
    return data;
  };

  const register = async (payload) => {
    const data = await apiRequest('register.php', {
      method: 'POST',
      body: JSON.stringify(payload),
    });
    setUser(data.user);
    return data;
  };

  const logout = async () => {
    await apiRequest('logout.php', { method: 'POST' });
    setUser(null);
  };

  return (
    <AuthContext.Provider value={{ user, loading, login, register, logout }}>
      {children}
    </AuthContext.Provider>
  );
}

export const useAuth = () => useContext(AuthContext);