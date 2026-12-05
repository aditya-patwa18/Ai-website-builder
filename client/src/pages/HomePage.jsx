import React, { useEffect, useState } from 'react'
import { useAppContext } from '../context/useAppContext'
import PromptInput from '../components/PromptInput'
import { homeTags } from '../assets/assets'
import { useNavigate } from 'react-router-dom'
import {
  ArrowRightIcon,
  Building2Icon,
  CheckCircle2Icon,
  ClockIcon,
  FileTextIcon,
  FileUpIcon,
  GlobeIcon,
  ImageIcon,
  LinkIcon,
  Loader2Icon,
  MapPinIcon,
  Share2Icon,
  ShieldCheckIcon,
  SparklesIcon,
  Trash2Icon,
  XIcon
} from 'lucide-react'
import moment from "moment";

const HomePage = () => {
  const navigate = useNavigate()
  const { user, projects, loadingProjects, generatingProject, loadProjects, handleGenerate, handleDelete, logout } = useAppContext()

  const [showBusinessForm, setShowBusinessForm] = useState(true);
  const [businessName, setBusinessName] = useState("");
  const [city, setCity] = useState("");
  const [googleBusinessUrl, setGoogleBusinessUrl] = useState("");
  const [socialLinks, setSocialLinks] = useState("");
  const [notes, setNotes] = useState("");
  const [files, setFiles] = useState([]);

  useEffect(() => {
    loadProjects()
  }, [loadProjects])

  const handleBusinessSubmit = (e) => {
    e.preventDefault();
    if (generatingProject) return;
    handleGenerate({
      businessName,
      city,
      googleBusinessUrl,
      socialLinks,
      notes,
      files,
    });
  };

  const canSubmitBusiness = Boolean(
    businessName.trim() || googleBusinessUrl.trim() || socialLinks.trim() || notes.trim() || files.length > 0
  );

  const getStatusBadge = (p) => {
    if (p.published) {
      return (
        <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-medium bg-emerald-50 text-emerald-700 border border-emerald-200/70">
          <GlobeIcon size={10} /> Published
        </span>
      );
    }
    if (p.status === "needs_clarification") {
      return (
        <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-medium bg-amber-50 text-amber-700 border border-amber-200/70">
          Needs Review
        </span>
      );
    }
    if (p.status === "pending" || p.status === "researching" || p.status === "generating") {
      return (
        <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-medium bg-indigo-50 text-indigo-700 border border-indigo-200/70">
          Building
        </span>
      );
    }
    return (
      <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-medium bg-zinc-100 text-zinc-600 border border-zinc-200/70">
        Draft
      </span>
    );
  };

  return (
    <div className="min-h-screen bg-[#FAFAFA] text-zinc-900 font-sans flex flex-col">
      {/* Top Navigation */}
      <header className="sticky top-0 z-20 bg-white/85 backdrop-blur-md border-b border-zinc-200/80">
        <div className="max-w-5xl mx-auto px-6 h-14 flex items-center justify-between">
          <div className="flex items-center gap-2.5">
            <div className="w-7 h-7 rounded-lg bg-zinc-900 flex items-center justify-center">
              <img src="/logo.svg" alt="logo" className="size-4" />
            </div>
            <span className="text-base font-semibold tracking-tight text-zinc-900">BuilderAI</span>
            <span className="hidden sm:inline-block text-[11px] text-zinc-400 font-medium pl-2 border-l border-zinc-200">
              Website Studio
            </span>
          </div>

          <div className="flex items-center gap-3 text-sm">
            <span className="text-zinc-600 font-medium hidden sm:inline">{user?.name}</span>
            <button
              onClick={logout}
              className="py-1.5 px-3 border border-zinc-200 text-zinc-700 hover:text-zinc-950 hover:bg-zinc-100 text-xs font-medium rounded-lg cursor-pointer bg-white transition"
            >
              Sign out
            </button>
          </div>
        </div>
      </header>

      {/* Main Content */}
      <main className="flex-1 max-w-3xl w-full mx-auto px-6 py-12 md:py-16">
        {/* Editorial Hero */}
        <div className="text-center max-w-2xl mx-auto">
          <div className="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-white border border-zinc-200/90 shadow-2xs text-xs font-medium text-zinc-600 mb-5">
            <ShieldCheckIcon size={13} className="text-emerald-600" />
            <span>Fact-checked from your files &amp; links — never invented</span>
          </div>

          <h1 className="text-3xl sm:text-5xl font-semibold tracking-tight text-zinc-950 leading-[1.12]">
            Share what you have. <br className="hidden sm:block" />
            Get a website that&apos;s ready to publish.
          </h1>
          <p className="text-sm sm:text-base text-zinc-500 mt-4 leading-relaxed max-w-xl mx-auto">
            Add your business name, links, PDFs, price lists, or photos. We verify your details, ask if anything disagrees, and build a clean site you can edit and publish.
          </p>

          {/* Mode Switcher */}
          <div className="inline-flex items-center gap-1 mt-7 bg-zinc-200/70 p-1 rounded-xl">
            <button
              type="button"
              onClick={() => setShowBusinessForm(true)}
              className={`px-4 py-1.5 rounded-lg text-xs font-medium transition cursor-pointer ${
                showBusinessForm
                  ? 'bg-white text-zinc-900 shadow-xs'
                  : 'text-zinc-600 hover:text-zinc-900'
              }`}
            >
              Business Details &amp; Files
            </button>
            <button
              type="button"
              onClick={() => setShowBusinessForm(false)}
              className={`px-4 py-1.5 rounded-lg text-xs font-medium transition cursor-pointer ${
                !showBusinessForm
                  ? 'bg-white text-zinc-900 shadow-xs'
                  : 'text-zinc-600 hover:text-zinc-900'
              }`}
            >
              Quick Prompt
            </button>
          </div>
        </div>

        {/* Intake Card */}
        <div className="mt-6">
          {showBusinessForm ? (
            <form
              onSubmit={handleBusinessSubmit}
              className="bg-white border border-zinc-200/90 rounded-2xl shadow-sm p-6 md:p-7 space-y-5"
            >
              <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                  <label className="block text-xs font-medium text-zinc-700 mb-1.5">
                    Business Name
                  </label>
                  <div className="flex items-center gap-2.5 bg-zinc-50/70 border border-zinc-200 rounded-xl px-3.5 py-2.5 focus-within:bg-white focus-within:border-zinc-900 focus-within:ring-2 focus-within:ring-zinc-900/10 transition">
                    <Building2Icon size={15} className="text-zinc-400 shrink-0" />
                    <input
                      type="text"
                      value={businessName}
                      onChange={(e) => setBusinessName(e.target.value)}
                      placeholder="e.g. Aroma Coffee Roasters"
                      className="w-full bg-transparent text-sm text-zinc-900 placeholder:text-zinc-400 outline-none"
                    />
                  </div>
                </div>

                <div>
                  <label className="block text-xs font-medium text-zinc-700 mb-1.5">
                    City / Location
                  </label>
                  <div className="flex items-center gap-2.5 bg-zinc-50/70 border border-zinc-200 rounded-xl px-3.5 py-2.5 focus-within:bg-white focus-within:border-zinc-900 focus-within:ring-2 focus-within:ring-zinc-900/10 transition">
                    <MapPinIcon size={15} className="text-zinc-400 shrink-0" />
                    <input
                      type="text"
                      value={city}
                      onChange={(e) => setCity(e.target.value)}
                      placeholder="e.g. Austin, TX"
                      className="w-full bg-transparent text-sm text-zinc-900 placeholder:text-zinc-400 outline-none"
                    />
                  </div>
                </div>
              </div>

              <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                  <label className="block text-xs font-medium text-zinc-700 mb-1.5">
                    Google Business Listing
                  </label>
                  <div className="flex items-center gap-2.5 bg-zinc-50/70 border border-zinc-200 rounded-xl px-3.5 py-2.5 focus-within:bg-white focus-within:border-zinc-900 focus-within:ring-2 focus-within:ring-zinc-900/10 transition">
                    <LinkIcon size={15} className="text-zinc-400 shrink-0" />
                    <input
                      type="url"
                      value={googleBusinessUrl}
                      onChange={(e) => setGoogleBusinessUrl(e.target.value)}
                      placeholder="https://maps.google.com/..."
                      className="w-full bg-transparent text-sm text-zinc-900 placeholder:text-zinc-400 outline-none"
                    />
                  </div>
                </div>

                <div>
                  <label className="block text-xs font-medium text-zinc-700 mb-1.5">
                    Social Media Links
                  </label>
                  <div className="flex items-center gap-2.5 bg-zinc-50/70 border border-zinc-200 rounded-xl px-3.5 py-2.5 focus-within:bg-white focus-within:border-zinc-900 focus-within:ring-2 focus-within:ring-zinc-900/10 transition">
                    <Share2Icon size={15} className="text-zinc-400 shrink-0" />
                    <input
                      type="text"
                      value={socialLinks}
                      onChange={(e) => setSocialLinks(e.target.value)}
                      placeholder="Instagram, Facebook, LinkedIn (comma-separated)"
                      className="w-full bg-transparent text-sm text-zinc-900 placeholder:text-zinc-400 outline-none"
                    />
                  </div>
                </div>
              </div>

              <div>
                <label className="block text-xs font-medium text-zinc-700 mb-1.5">
                  Files: PDFs, Price Lists &amp; Photos
                </label>
                <label className="flex flex-col sm:flex-row items-center justify-center gap-2.5 border border-dashed border-zinc-300 bg-zinc-50/60 hover:bg-zinc-100/70 hover:border-zinc-400 rounded-xl p-4 text-xs text-zinc-600 cursor-pointer transition">
                  <FileUpIcon size={16} className="text-zinc-500" />
                  <span>
                    <span className="font-medium text-zinc-900">Click to upload</span> brochures (PDF), menus/price lists (CSV, TXT), or business photos
                  </span>
                  <input
                    type="file"
                    multiple
                    accept=".pdf,.csv,.txt,.json,.md,.jpg,.jpeg,.png,.webp"
                    hidden
                    onChange={(e) => setFiles((prev) => [...prev, ...Array.from(e.target.files || [])])}
                  />
                </label>

                {files.length > 0 && (
                  <div className="flex flex-wrap gap-2 mt-2.5">
                    {files.map((f, idx) => {
                      const isImage = f.type?.startsWith('image/');
                      return (
                        <span
                          key={idx}
                          className="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-zinc-100 border border-zinc-200 text-xs text-zinc-700"
                        >
                          {isImage ? <ImageIcon size={12} className="text-zinc-500" /> : <FileTextIcon size={12} className="text-zinc-500" />}
                          <span className="max-w-[180px] truncate">{f.name}</span>
                          <button
                            type="button"
                            onClick={() => setFiles((prev) => prev.filter((_, i) => i !== idx))}
                            className="text-zinc-400 hover:text-red-600 cursor-pointer ml-0.5"
                          >
                            <XIcon size={12} />
                          </button>
                        </span>
                      );
                    })}
                  </div>
                )}
              </div>

              <div>
                <label className="block text-xs font-medium text-zinc-700 mb-1.5">
                  Notes or Style Preferences <span className="text-zinc-400 font-normal">(optional)</span>
                </label>
                <textarea
                  rows={2}
                  value={notes}
                  onChange={(e) => setNotes(e.target.value)}
                  placeholder="Share anything else — your story, opening hours, target audience, or colors you like..."
                  className="w-full bg-zinc-50/70 border border-zinc-200 rounded-xl px-3.5 py-2.5 text-sm text-zinc-900 placeholder:text-zinc-400 outline-none focus:bg-white focus:border-zinc-900 focus:ring-2 focus:ring-zinc-900/10 resize-none transition"
                />
              </div>

              <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pt-1">
                <p className="text-xs text-zinc-400 flex items-center gap-1.5">
                  <CheckCircle2Icon size={13} className="text-emerald-600 shrink-0" />
                  Any mix of inputs works — we&apos;ll ask if anything is unclear.
                </p>
                <button
                  type="submit"
                  disabled={generatingProject || !canSubmitBusiness}
                  className="inline-flex items-center justify-center gap-2 px-5 py-2.5 rounded-xl bg-zinc-900 hover:bg-zinc-800 text-white text-sm font-medium disabled:opacity-40 cursor-pointer transition shadow-xs"
                >
                  {generatingProject ? <Loader2Icon size={16} className="animate-spin" /> : <SparklesIcon size={16} />}
                  Build My Website
                </button>
              </div>
            </form>
          ) : (
            <div className="bg-white border border-zinc-200/90 rounded-2xl shadow-sm p-5 space-y-4">
              <PromptInput
                onSubmit={handleGenerate}
                loading={generatingProject}
                placeholder="Describe the website you want to build..."
                large
                autoFocus
              />
              <div className="flex flex-wrap gap-2 pt-1">
                {homeTags.slice(0, 6).map((tag, i) => (
                  <button
                    key={i}
                    type="button"
                    onClick={() => handleGenerate(tag)}
                    disabled={generatingProject}
                    className="px-3 py-1 rounded-full text-xs text-zinc-600 bg-zinc-100 hover:bg-zinc-200/80 hover:text-zinc-900 transition cursor-pointer font-medium"
                  >
                    {tag}
                  </button>
                ))}
              </div>
            </div>
          )}
        </div>

        {/* Projects List */}
        {!loadingProjects && projects.length > 0 && (
          <section className="mt-12">
            <div className="flex items-center justify-between pb-3 mb-3 border-b border-zinc-200">
              <h2 className="text-xs font-semibold uppercase text-zinc-500 tracking-wider">
                Your Websites
              </h2>
              <span className="text-xs text-zinc-400">
                {projects.length} {projects.length === 1 ? "project" : "projects"}
              </span>
            </div>

            <div className="grid grid-cols-1 gap-2.5">
              {projects.map((p) => (
                <div
                  key={p._id}
                  onClick={() => navigate(`/builder/${p._id}`)}
                  className="bg-white border border-zinc-200/90 rounded-xl px-4 py-3.5 flex items-center justify-between group hover:border-zinc-300 hover:shadow-xs cursor-pointer transition-all"
                >
                  <div className="flex-1 min-w-0 pr-4">
                    <div className="flex items-center gap-2.5">
                      <p className="text-sm font-medium text-zinc-900 truncate">{p.name}</p>
                      {getStatusBadge(p)}
                    </div>
                    <div className="flex items-center gap-3 mt-1">
                      <span className="text-xs text-zinc-400 flex items-center gap-1">
                        <ClockIcon size={11} />
                        {moment(p.updatedAt || p.createdAt).fromNow()}
                      </span>
                      <span className="text-xs text-zinc-400 font-medium">v{p.version}</span>
                    </div>
                  </div>

                  <div className="flex items-center gap-1.5">
                    <button
                      onClick={(e) => {
                        e.stopPropagation();
                        handleDelete(p._id);
                      }}
                      title="Delete project"
                      className="p-2 rounded-lg text-zinc-400 hover:text-red-600 hover:bg-red-50 opacity-0 group-hover:opacity-100 transition cursor-pointer"
                    >
                      <Trash2Icon size={14} />
                    </button>
                    <div className="p-1.5 rounded-lg text-zinc-400 group-hover:text-zinc-900 group-hover:bg-zinc-100 transition">
                      <ArrowRightIcon size={14} />
                    </div>
                  </div>
                </div>
              ))}
            </div>
          </section>
        )}
      </main>
    </div>
  )
}

export default HomePage
