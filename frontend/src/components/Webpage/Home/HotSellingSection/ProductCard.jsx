"use client"

import Image from "next/image"
import Link from "next/link"
import { useRouter } from 'next/navigation'

const ProductCard = ({ product }) => {
  const router = useRouter()
  const { id, name, image, badge, category, size_prices } = product

  // Get the first size's price information
  const defaultSize = size_prices?.[0] || {}
  const originalPrice = defaultSize.mrp || 0
  const discountedPrice = defaultSize.price || originalPrice
  const discount = originalPrice ? Math.round(((originalPrice - discountedPrice) / originalPrice) * 100) : 0

  const handleQuickView = () => {
    router.push(`/products/${id}`)
  }

  return (
    <div className="group relative">
      {/* Product Image with Badge */}
      <div className="relative overflow-hidden mb-3">
        <Link href={`/products/${id}`}>
          <div className="aspect-[3/4] relative">
            <Image
              src={image}
              alt={name}
              fill
              className="object-cover transition-transform duration-500 group-hover:scale-105"
            />
          </div>
        </Link>

        {/* Badge */}
        {badge && (
          <span 
            className="absolute top-2 left-2 text-xs px-2 py-1 rounded"
            style={{
              background:
                badge === "New arrival" ? "#e6f9ec" :
                badge === "Best Seller" ? "#e6f0fa" :
                badge === "Hot Selling" ? "#fff4e6" :
                badge === "Trending" ? "#f3e6fa" :
                badge === "Limited" ? "#fae6e6" :
                badge === "Premium" ? "#fffbe6" : "#f3f4f6",
              color:
                badge === "New arrival" ? "#1db954" :
                badge === "Best Seller" ? "#2563eb" :
                badge === "Hot Selling" ? "#f97316" :
                badge === "Trending" ? "#a21caf" :
                badge === "Limited" ? "#dc2626" :
                badge === "Premium" ? "#eab308" : "#374151"
            }}
          >
            {badge}
          </span>
        )}

        {/* Quick Actions */}
        <div className="absolute bottom-0 left-0 right-0 bg-[#ed1c75] bg-opacity-90 py-3 px-2 transform translate-y-full opacity-0 group-hover:translate-y-0 group-hover:opacity-100 transition-all duration-300">
          <div className="flex justify-center space-x-2 text-white">
            <button 
              onClick={handleQuickView}
              className="text-xs md:text-sm hover:underline"
            >
              Quick View
            </button>
            {/* <span className="text-white">|</span>
            <button className="text-xs md:text-sm hover:underline">
              Add to Cart
            </button> */}
          </div>
        </div>
      </div>

      {/* Product Info */}
      <div className="text-center">
        <p className="text-xs text-gray-500 mb-1">{category}</p>
        <h3 className="text-sm md:text-base font-medium mb-1">
          <Link href={`/products/${id}`} className="hover:underline">
            {name}
          </Link>
        </h3>
        <div className="flex items-center justify-center gap-2">
          <span className="text-sm md:text-base font-semibold">₹{discountedPrice}</span>
          {discountedPrice < originalPrice && (
            <>
              <span className="text-xs md:text-sm text-gray-500 line-through">
                ₹{originalPrice}
              </span>
              <span className="text-xs md:text-sm text-green-600">
                ({discount}% OFF)
              </span>
            </>
          )}
        </div>
      </div>
    </div>
  )
}

export default ProductCard
