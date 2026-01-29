"use client"

import { useState, useEffect } from "react"
import { Eye, Edit, ChevronLeft, ChevronRight, Search, ChevronDown, SlidersHorizontal, CheckCircle } from "lucide-react"
import Link from "next/link"
import { Table, TableHeader, TableBody, TableHead, TableRow, TableCell } from "@/components/ui/table"
import { Button } from "@/components/ui/button"
import { Card, CardHeader, CardContent } from "@/components/ui/card"
import axios from '../../../lib/axios'
import { DropdownMenu, DropdownMenuTrigger, DropdownMenuContent, DropdownMenuLabel, DropdownMenuItem } from "@/components/ui/dropdown-menu"

const OnlineCustomers = () => {
  // Add states for search and filter
  const [searchTerm, setSearchTerm] = useState("")
  const [statusFilter, setStatusFilter] = useState("all")
  const [showFilter, setShowFilter] = useState(false)
  const [currentPage, setCurrentPage] = useState(1)
  const [itemsPerPage] = useState(10)
  const [customers, setCustomers] = useState([])
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState(null)

  // Fetch customers data
  useEffect(() => {
    const fetchCustomers = async () => {
      try {
        setLoading(true)
        const response = await axios.get('/api/admin/users')
        setCustomers(response.data)
        setError(null)
      } catch (err) {
        // console.error('Error fetching customers:', err)
        setError('Failed to load customers data')
      } finally {
        setLoading(false)
      }
    }

    fetchCustomers()
  }, [])

  // Filter data based on search and status
  const filteredCustomers = customers.filter(customer => {
    const matchesSearch = 
      customer.id.toString().toLowerCase().includes(searchTerm.toLowerCase()) ||
      customer.name.toLowerCase().includes(searchTerm.toLowerCase()) ||
      customer.phone.toLowerCase().includes(searchTerm.toLowerCase()) ||
      customer.email.toLowerCase().includes(searchTerm.toLowerCase())

    const matchesStatus = 
      statusFilter === "all" || 
      (statusFilter === "active" && customer.email_verified_at) ||
      (statusFilter === "inactive" && !customer.email_verified_at)

    return matchesSearch && matchesStatus
  })

  // Calculate pagination with filtered data
  const indexOfLastItem = currentPage * itemsPerPage
  const indexOfFirstItem = indexOfLastItem - itemsPerPage
  const totalItems = filteredCustomers.length
  const totalPages = Math.ceil(totalItems / itemsPerPage)
  const currentItems = filteredCustomers.slice(indexOfFirstItem, indexOfLastItem)

  // Handle page change
  const handlePageChange = (pageNumber) => {
    setCurrentPage(pageNumber)
  }

  // Handle search change
  const handleSearch = (e) => {
    setSearchTerm(e.target.value)
    setCurrentPage(1)
  }

  // Generate page numbers
  const pageNumbers = []
  for (let i = 1; i <= totalPages; i++) {
    pageNumbers.push(i)
  }

  return (
   <div className="bg-gray-100 min-h-screen p-4">
    <Card>
      <CardHeader>
        <div className="flex flex-col space-y-4">
          <h2 className="text-2xl font-semibold">Online Customers</h2>
          
          {/* Search and Filter Section */}
          <div className="flex flex-col sm:flex-row justify-between gap-4">
            <div className="relative flex-1">
              <Search className="absolute left-3 top-1/2 transform -translate-y-1/2 text-gray-400 h-4 w-4" />
              <input
                type="text"
                value={searchTerm}
                onChange={handleSearch}
                placeholder="Search..."
                className="pl-10 pr-4 py-2 border rounded-md w-full max-w-md focus:outline-none focus:ring-1 focus:ring-[#eb1c75]"
              />
            </div>
            {/* <div className="relative">
              <DropdownMenu>
                <DropdownMenuTrigger asChild>
                  <Button 
                    variant="outline"
                    size="default"
                    className="bg-[#eb1c75] hover:bg-pink-400 text-white flex items-center gap-2"
                  >
                    <SlidersHorizontal className="h-4 w-4" />
                    Status
                    <ChevronDown className="h-4 w-4 ml-2" />
                  </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent className="w-48">
                  <DropdownMenuLabel>Filter Status</DropdownMenuLabel>
                  <DropdownMenuItem 
                    className={`flex items-center justify-between ${
                      statusFilter === 'all' ? 'text-pink-600' : ''
                    }`}
                    onClick={() => {
                      setStatusFilter('all')
                      setCurrentPage(1)
                    }}
                  >
                    All
                    {statusFilter === 'all' && <CheckCircle className="h-4 w-4" />}
                  </DropdownMenuItem>
                  <DropdownMenuItem
                    className={`flex items-center justify-between ${
                      statusFilter === 'active' ? 'text-pink-600' : ''
                    }`}
                    onClick={() => {
                      setStatusFilter('active')
                      setCurrentPage(1)
                    }}
                  >
                    Active
                    {statusFilter === 'active' && <CheckCircle className="h-4 w-4" />}
                  </DropdownMenuItem>
                  <DropdownMenuItem
                    className={`flex items-center justify-between ${
                      statusFilter === 'inactive' ? 'text-pink-600' : ''
                    }`}
                    onClick={() => {
                      setStatusFilter('inactive')
                      setCurrentPage(1)
                    }}
                  >
                    Inactive
                    {statusFilter === 'inactive' && <CheckCircle className="h-4 w-4" />}
                  </DropdownMenuItem>
                </DropdownMenuContent>
              </DropdownMenu>
            </div> */}
          </div>
        </div>
      </CardHeader>
      <CardContent>
        {loading ? (
          <div className="flex justify-center items-center h-64">
            <div className="animate-spin rounded-full h-8 w-8 border-b-2 border-[#eb1c75]"></div>
          </div>
        ) : error ? (
          <div className="text-center text-red-500 py-4">{error}</div>
        ) : (
          <>
            {/* Table */}
            <div className="rounded-md border">
              <Table>
                <TableHeader className="bg-[#eb1c75]">
                  <TableRow>
                    <TableHead className="text-white font-medium text-center">Customer ID</TableHead>
                    <TableHead className="text-white font-medium text-center">Name</TableHead>
                    <TableHead className="text-white font-medium hidden md:table-cell text-center">Phone Number</TableHead>
                    <TableHead className="text-white font-medium hidden sm:table-cell text-center">Email</TableHead>
                    <TableHead className="text-white font-medium hidden sm:table-cell text-center">Status</TableHead>
                    <TableHead className="text-white font-medium text-center">Action</TableHead>
                  </TableRow>
                </TableHeader>
                <TableBody>
                  {currentItems.map((customer) => (
                    <TableRow key={customer.id}>
                      <TableCell className="font-medium text-center">{customer.id}</TableCell>
                      <TableCell className="text-center">{customer.name}</TableCell>
                      <TableCell className="hidden md:table-cell text-center">{customer.phone}</TableCell>
                      <TableCell className="hidden sm:table-cell text-center">{customer.email}</TableCell>
                      <TableCell className="hidden sm:table-cell text-center">
                        <span 
                          className={`inline-flex items-center px-2 py-1 rounded-full text-xs font-medium ${
                            customer.email_verified_at 
                              ? 'bg-green-100 text-green-800'
                              : 'bg-red-100 text-red-800'
                          }`}
                        >
                          {customer.email_verified_at ? 'Active' : 'Inactive'}
                        </span>
                      </TableCell>
                      <TableCell className="text-center">
                        <div className="flex justify-center">
                          <Button variant="ghost" size="icon" asChild>
                            <Link href={`/admin/dashboard/contact/customer/view/${customer.id}`}>
                              <Eye className="h-4 w-4 text-pink-400" />
                            </Link>
                          </Button>
                        </div>
                      </TableCell>
                    </TableRow>
                  ))}
                </TableBody>
              </Table>
            </div>

            {/* Pagination */}
            <div className="flex flex-col sm:flex-row items-center justify-between pt-4 gap-4">
              <div className="text-sm text-muted-foreground order-2 sm:order-1">
                Showing {indexOfFirstItem + 1} to {Math.min(indexOfLastItem, totalItems)} of {totalItems} entries
              </div>
              <div className="flex items-center gap-1 order-1 sm:order-2">
                <Button 
                  variant="outline" 
                  size="icon" 
                  className="h-8 w-8"
                  onClick={() => handlePageChange(currentPage - 1)}
                  disabled={currentPage === 1}
                >
                  <ChevronLeft className="h-4 w-4" />
                </Button>
                
                <div className="hidden sm:flex gap-1">
                  {pageNumbers.map((number) => (
                    <Button
                      key={number}
                      variant={currentPage === number ? "default" : "outline"}
                      size="sm"
                      className={`h-8 w-8 ${
                        currentPage === number ? "bg-pink-500 hover:bg-pink-600" : ""
                      }`}
                      onClick={() => handlePageChange(number)}
                    >
                      {number}
                    </Button>
                  ))}
                </div>
                
                <div className="sm:hidden">
                  <span className="mx-2">
                    Page {currentPage} of {totalPages}
                  </span>
                </div>
                
                <Button 
                  variant="outline" 
                  size="icon" 
                  className="h-8 w-8"
                  onClick={() => handlePageChange(currentPage + 1)}
                  disabled={currentPage === totalPages}
                >
                  <ChevronRight className="h-4 w-4" />
                </Button>
              </div>
            </div>
          </>
        )}
      </CardContent>
    </Card>
   </div>
  )
}

export default OnlineCustomers
