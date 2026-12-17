import { Link } from 'react-router-dom'

export function Brand() {
  return (
    <Link to="/" className="inline-flex items-center gap-3 text-[#1B2430] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#C8102E]">
      <span aria-hidden="true" className="grid h-9 w-9 place-items-center rounded-full bg-[#C8102E] text-sm font-extrabold text-white">
        W
      </span>
      <span className="text-lg font-extrabold tracking-tight">WHOOSH</span>
    </Link>
  )
}
