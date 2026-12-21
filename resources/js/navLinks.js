// Navbar + Footer duto jaygatei ei list theke link dekhabe.
// Notun link add korte hole shudhu ekhane ekta object add koro.
//
// routeName : Ziggy route name
// hash      : dile oi page er section e scroll kore (jemon 'slots')
// startsWith: active highlight er jonno url prefix (na dile exact '/' match)
export const navLinks = [
  { key: 'home', label: 'Home', routeName: 'home' },
  { key: 'about', label: 'About', routeName: 'about', startsWith: '/about' },
  { key: 'slots', label: 'Booking Slots', routeName: 'home', hash: 'slots' },
  { key: 'gallery', label: 'Gallery', routeName: 'gallery', startsWith: '/gallery' },
  { key: 'contact', label: 'Contact Us', routeName: 'contact', startsWith: '/contact' },
]