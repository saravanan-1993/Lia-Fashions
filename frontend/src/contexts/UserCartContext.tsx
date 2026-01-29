"use client"

import {
  createContext,
  useContext,
  useState,
  useEffect,
  ReactNode,
} from "react";
import { useUserAuth } from "./UserAuthContext";
import axios from "../lib/axios";

// Define interface for cart item
interface CartItem {
  id: number;
  product_name: string;
  unit_price: number;
  quantity: number;
  subtotal: string;
  tax_amount: string;
  product?: {
    tax_percentage?: number;
  };
  [key: string]: unknown; // For other properties
}

// Define interface for cart data
interface CartData {
  items: CartItem[];
  [key: string]: unknown; // For other properties
}

interface CartContextType {
  cartCount: number;
  cartData: CartData | null;
  updateCartData: () => Promise<void>;
  updateCartItem: (itemId: number, quantity: number) => Promise<void>;
  isLoading: boolean;
}

const UserCartContext = createContext<CartContextType>({
  cartCount: 0,
  cartData: null,
  updateCartData: async () => {},
  updateCartItem: async () => {},
  isLoading: true,
});

export function UserCartProvider({ children }: { children: ReactNode }) {
  const [cartData, setCartData] = useState<CartData | null>(null);
  const [cartCount, setCartCount] = useState(0);
  const [isLoading, setIsLoading] = useState(true);
  const { isAuthenticated } = useUserAuth();

  const updateCartData = async () => {
    setIsLoading(true);
    if (!isAuthenticated) {
      setCartCount(0);
      setCartData(null);
      setIsLoading(false);
      return;
    }
    
    try {
      const { data } = await axios.get("/api/cart");
      setCartData(data);
      setCartCount(data?.items?.length || 0);
    } catch (error) {
      // console.error("Failed to fetch cart data:", error);
    } finally {
      setIsLoading(false);
    }
  };

  // Optimistic update for cart items
  const updateCartItem = async (itemId: number, newQuantity: number) => {
    if (!cartData || !cartData.items) return;
    
    // First update UI optimistically
    const updatedItems = cartData.items.map(item => 
      item.id === itemId 
        ? { 
            ...item, 
            quantity: newQuantity,
            subtotal: (item.unit_price * newQuantity).toFixed(2),
            tax_amount: ((item.unit_price * newQuantity * (item.product?.tax_percentage || 0)) / 100).toFixed(2)
          }
        : item
    );

    setCartData({
      ...cartData,
      items: updatedItems
    });

    try {
      // Then send API request
      const { data } = await axios.patch(`/api/cart/items/${itemId}`, {
        quantity: newQuantity
      });
      
      // Update with server response if needed
      setCartData(data);
    } catch (error) {
      // console.error("Failed to update cart item:", error);
      // Revert to original data by refreshing cart
      updateCartData();
    }
  };

  // Update cart data whenever auth state changes
  useEffect(() => {
    updateCartData();
  }, [isAuthenticated]);

  // Set up interval to refresh cart data less frequently
  useEffect(() => {
    if (isAuthenticated) {
      const interval = setInterval(updateCartData, 60000); // Update every minute instead of 30 seconds
      return () => clearInterval(interval);
    }
  }, [isAuthenticated]);

  return (
    <UserCartContext.Provider value={{ cartCount, cartData, updateCartData, updateCartItem, isLoading }}>
      {children}
    </UserCartContext.Provider>
  );
}

export const useUserCart = () => useContext(UserCartContext);
