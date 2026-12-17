import type { Station } from '../types/api'

interface RouteLineProps {
  stations: Station[]
  origin?: string
  destination?: string
}

export function RouteLine({ stations, origin, destination }: RouteLineProps) {
  const originIndex = stations.findIndex((station) => station.code === origin)
  const destinationIndex = stations.findIndex((station) => station.code === destination)
  const start = Math.min(originIndex, destinationIndex)
  const end = Math.max(originIndex, destinationIndex)
  const hasSegment = originIndex >= 0 && destinationIndex >= 0
  const segmentLeft = hasSegment ? 12.5 + start * 25 : 0
  const segmentWidth = hasSegment ? (end - start) * 25 : 0

  return (
    <div className="rounded-xl border border-[#C9CFD6] bg-white px-4 py-5" aria-label="Diagram lintas kereta">
      <div className="relative grid grid-cols-4 gap-2">
        <div className="absolute left-[12.5%] right-[12.5%] top-3 h-0.5 bg-[#C9CFD6]" />
        {hasSegment && (
          <div
            aria-hidden="true"
            className="absolute top-3 h-0.5 bg-[#C8102E]"
            style={{ left: `${segmentLeft}%`, width: `${segmentWidth}%` }}
          />
        )}
        {stations.map((station, index) => {
          const selected = hasSegment && index >= start && index <= end
          const endpoint = selected && (index === originIndex || index === destinationIndex)

          return (
            <div key={station.code} className="relative z-10 flex flex-col items-center text-center">
              <span
                aria-hidden="true"
                className={`h-6 w-6 rounded-full border-2 bg-white ${
                  endpoint
                    ? 'border-[#C8102E] bg-[#C8102E]'
                    : selected
                      ? 'border-[#C8102E]'
                      : 'border-[#C9CFD6]'
                }`}
              />
              <span className={`mt-2 text-xs ${endpoint ? 'font-extrabold text-[#C8102E]' : selected ? 'font-bold text-[#C8102E]' : 'font-bold text-[#1B2430]'}`}>
                {station.name}
              </span>
              <span className="text-[10px] text-[#607080]">{station.code}</span>
            </div>
          )
        })}
      </div>
    </div>
  )
}
