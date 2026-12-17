import { BrowserRouter, Route, Routes, useLocation } from 'react-router-dom'
import { AppLayout } from './components/AppLayout'
import { ProtectedRoute } from './components/ProtectedRoute'
import { AuthPage } from './pages/AuthPage'
import { HomePage } from './pages/HomePage'
import { NotFoundPage } from './pages/NotFoundPage'
import { OrderDetailPage } from './pages/OrderDetailPage'
import { OrdersPage } from './pages/OrdersPage'
import { PassengersPage } from './pages/PassengersPage'
import { PaymentPage } from './pages/PaymentPage'
import { ProfilePage } from './pages/ProfilePage'
import { SeatsPage } from './pages/SeatsPage'
import { TicketsPage } from './pages/TicketsPage'

function HomeRoute() {
  const location = useLocation()

  return <HomePage key={location.search} />
}

function App() {
  return (
    <BrowserRouter>
      <Routes>
        <Route element={<AppLayout />}>
          <Route index element={<HomeRoute />} />
          <Route path="kursi/:scheduleId" element={<SeatsPage />} />
          <Route path="masuk" element={<AuthPage mode="login" />} />
          <Route path="daftar" element={<AuthPage mode="register" />} />
          <Route element={<ProtectedRoute />}>
            <Route path="profil" element={<ProfilePage />} />
            <Route path="penumpang" element={<PassengersPage />} />
            <Route path="pesanan" element={<OrdersPage />} />
            <Route path="pesanan/:code" element={<OrderDetailPage />} />
            <Route path="bayar/:code" element={<PaymentPage />} />
            <Route path="tiket/:code" element={<TicketsPage />} />
          </Route>
          <Route path="*" element={<NotFoundPage />} />
        </Route>
      </Routes>
    </BrowserRouter>
  )
}

export default App
