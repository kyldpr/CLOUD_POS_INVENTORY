import React, { useEffect, useRef, useState } from 'react';
import { AnimatePresence, motion } from 'motion/react';
import { Check, ChevronDown } from 'lucide-react';

export interface ComboboxOption {
  value: string;
  label: string;
  hint?: string;
}

interface CurvedComboboxProps {
  value: string;
  onChange: (value: string) => void;
  options: ComboboxOption[];
  ariaLabel: string;
  icon?: React.ReactNode;
  className?: string;
}

const springTap = { type: 'spring' as const, stiffness: 440, damping: 26 };

export const CurvedCombobox: React.FC<CurvedComboboxProps> = ({
  value,
  onChange,
  options,
  ariaLabel,
  icon,
  className = '',
}) => {
  const [open, setOpen] = useState(false);
  const containerRef = useRef<HTMLDivElement>(null);

  const selectedOption = options.find((o) => o.value === value) || options[0];

  useEffect(() => {
    const handleClickOutside = (e: MouseEvent) => {
      if (containerRef.current && !containerRef.current.contains(e.target as Node)) {
        setOpen(false);
      }
    };
    const handleEscape = (e: KeyboardEvent) => {
      if (e.key === 'Escape') setOpen(false);
    };
    document.addEventListener('mousedown', handleClickOutside);
    document.addEventListener('keydown', handleEscape);
    return () => {
      document.removeEventListener('mousedown', handleClickOutside);
      document.removeEventListener('keydown', handleEscape);
    };
  }, []);

  return (
    <div ref={containerRef} className={`relative ${className}`}>
      <motion.button
        type="button"
        whileTap={{ scale: 0.98 }}
        transition={springTap}
        aria-label={ariaLabel}
        aria-haspopup="listbox"
        aria-expanded={open}
        onClick={() => setOpen((prev) => !prev)}
        className={`w-full min-h-[46px] px-4 py-2.5 rounded-2xl border bg-[#F8FCF9] hover:bg-white text-sm font-medium text-[#132A1F] flex items-center justify-between gap-2.5 cursor-pointer transition ${
          open
            ? 'border-[#2E6F4D] ring-2 ring-[#2E6F4D]/30 bg-white'
            : 'border-[#CFE2D6] hover:border-[#4A8B66]'
        }`}
      >
        <span className="flex items-center gap-2.5 min-w-0">
          {icon && (
            <span className="w-6 h-6 rounded-lg bg-[#E8F3EC] text-[#1B3B2B] flex items-center justify-center shrink-0">
              {icon}
            </span>
          )}
          <span className="truncate font-semibold">{selectedOption?.label ?? value}</span>
        </span>
        <ChevronDown
          className={`w-4 h-4 text-[#4A8B66] shrink-0 transition-transform duration-200 ${
            open ? 'rotate-180 text-[#1B3B2B]' : ''
          }`}
        />
      </motion.button>

      <AnimatePresence>
        {open && (
          <motion.div
            role="listbox"
            aria-label={ariaLabel}
            initial={{ opacity: 0, y: -6, scale: 0.97 }}
            animate={{ opacity: 1, y: 0, scale: 1 }}
            exit={{ opacity: 0, y: -6, scale: 0.97 }}
            transition={{ duration: 0.16, ease: [0.16, 1, 0.3, 1] }}
            className="absolute left-0 right-0 mt-2 z-50 bg-white/95 backdrop-blur-xl border border-[#CFE2D6] rounded-3xl p-2 shadow-[0_18px_40px_-10px_rgba(14,34,24,0.22)] space-y-1 max-h-60 overflow-y-auto"
          >
            {options.map((opt) => {
              const isSelected = opt.value === value;
              return (
                <button
                  key={opt.value}
                  type="button"
                  role="option"
                  aria-selected={isSelected}
                  onClick={() => {
                    onChange(opt.value);
                    setOpen(false);
                  }}
                  className={`w-full text-left px-3.5 py-2.5 rounded-2xl text-sm flex items-center justify-between gap-2 transition cursor-pointer ${
                    isSelected
                      ? 'bg-gradient-to-r from-[#132A1F] to-[#2E6F4D] text-white font-semibold shadow-xs'
                      : 'text-[#132A1F] hover:bg-[#E8F3EC] font-medium'
                  }`}
                >
                  <div className="min-w-0">
                    <div className="truncate">{opt.label}</div>
                    {opt.hint && (
                      <div className={`text-[11px] truncate ${isSelected ? 'text-[#C6E6D2]' : 'text-[#4A8B66]'}`}>
                        {opt.hint}
                      </div>
                    )}
                  </div>
                  {isSelected && <Check className="w-4 h-4 text-[#A7D7B8] shrink-0" />}
                </button>
              );
            })}
          </motion.div>
        )}
      </AnimatePresence>
    </div>
  );
};
