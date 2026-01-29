'use client';
import { createContext, useContext, useState, useEffect } from 'react';
import { useRouter } from 'next/navigation';
import Cookies from 'js-cookie';
import axios from '../lib/axios';

const UserAuthContext = createContext({
    isAuthenticated: false,
    isLoading: true,
    user: null,
    setAuth: () => {},
    logout: () => {}
});

export function UserAuthProvider({ children }) {
    const [state, setState] = useState({
        isAuthenticated: false,
        isLoading: true,
        user: null
    });
    const router = useRouter();

    // Add a function to watch token changes
    const watchToken = () => {
        const token = Cookies.get('user-token');
        if (!token && state.isAuthenticated) {
            setState({
                isAuthenticated: false,
                isLoading: false,
                user: null
            });
            delete axios.defaults.headers.common['Authorization'];
        }
    };

    useEffect(() => {
        // Watch for token changes every second
        const tokenWatcher = setInterval(watchToken, 1000);
        
        const checkAuth = async () => {
            try {
                const token = Cookies.get('user-token');
                
                if (!token) {
                    setState({
                        isAuthenticated: false,
                        isLoading: false,
                        user: null
                    });
                    delete axios.defaults.headers.common['Authorization'];
                    return;
                }

                axios.defaults.headers.common['Authorization'] = `Bearer ${token}`;
                const response = await axios.get('/api/user');
                
                setState({
                    isAuthenticated: true,
                    isLoading: false,
                    user: response.data
                });
            } catch (error) {
                // console.error('Auth check failed:', error);
                Cookies.remove('user-token');
                delete axios.defaults.headers.common['Authorization'];
                setState({
                    isAuthenticated: false,
                    isLoading: false,
                    user: null
                });
            }
        };

        checkAuth();

        // Clean up intervals on unmount
        return () => {
            clearInterval(tokenWatcher);
        };
    }, []); // Empty dependency array to run only on mount

    const setAuth = (token, userData) => {
        // Set token in cookie
        Cookies.set('user-token', token, { expires: 7 });
        
        // Set token in axios headers
        axios.defaults.headers.common['Authorization'] = `Bearer ${token}`;
        
        // Update state
        setState({
            isAuthenticated: true,
            isLoading: false,
            user: userData
        });
    };

    const logout = async () => {
        try {
            // Call logout API endpoint if you have one
            await axios.post('/api/logout');
        } catch (error) {
            // console.error('Logout error:', error);
        } finally {
            // Clear everything regardless of API call success
            Cookies.remove('user-token');
            delete axios.defaults.headers.common['Authorization'];
            setState({
                isAuthenticated: false,
                isLoading: false,
                user: null
            });
            router.push('/login');
        }
    };

    return (
        <UserAuthContext.Provider value={{ ...state, setAuth, logout }}>
            {children}
        </UserAuthContext.Provider>
    );
}

export const useUserAuth = () => {
    const context = useContext(UserAuthContext);
    if (!context) {
        throw new Error('useUserAuth must be used within UserAuthProvider');
    }
    return context;
};
