import { useEffect, useState } from 'react'
import { useAppContext } from '../context/useAppContext'
import { useNavigate, useParams } from 'react-router-dom';
import Loading from '../components/Loading';
import BuilderHeader from '../components/BuilderHeader';
import { FolderTreeIcon, MessageSquareIcon, RefreshCwIcon } from 'lucide-react';
import ChatPanel from '../components/ChatPanel';
import FileExplorer from '../components/FileExplorer';
import PreviewPanel from '../components/PreviewPanel';
import AgentProgressDashboard from '../components/AgentProgressDashboard';
import ClarificationPanel from '../components/ClarificationPanel';
import PublishModal from '../components/PublishModal';
import api from '../api/api';
import toast from 'react-hot-toast';
import { exportProjectZip } from '../utils/exportProject';

const BuilderPage = () => {

  const {id} = useParams()
  const navigate = useNavigate()
  const [leftTab, setLeftTab] = useState("chat");
  const [publishing, setPublishing] = useState(false);
  const [publishUrl, setPublishUrl] = useState(null);

  const [sectionTarget, setSectionTarget] = useState("Hero");

  const {activeProject, loadingActiveProject, activeFile, showCode, setActiveFile, setShowCode, loadProject, logout, chatLoading, handleChat, handleResolveClarification, handleRegenerateSection} = useAppContext();



  useEffect(()=>{
    if(!id) return;
    loadProject(id)
  },[id, loadProject])

   

  const handleOpenPreview = ()=>{
    if(!id) return;
    window.open(`/preview/${id}`, "_blank")
  }

  const handlePublish = async () => {
    if(!id) return;
    setPublishing(true)
    try {
      await api.post(`/api/projects/${id}/publish`);
      const url = `${window.location.origin}/publish/${id}`;
      setPublishUrl(url);
      toast.success("Website published successfully!")
    } catch (err) {
      console.error("Publish failed:", err);
      toast.error(err?.response?.data?.error || "Publish failed");
    }finally{
      setPublishing(false)
    }
  }

  const handleDownload = () => {
    if(!activeProject) return;
    exportProjectZip(activeProject)
  }

  if(loadingActiveProject || !activeProject){
    return <Loading />
  }

  return (
    <div className="h-screen flex flex-col bg-white overflow-hidden text-zinc-900 relative">
      {/* Top Bar Header */}
      <BuilderHeader
      projectName={activeProject.name}
      version={activeProject.version}
      showCode={showCode}
      publishing={publishing}
      onToggleShowCode={()=> setShowCode(!showCode)}
      onOpenPreview={handleOpenPreview}
      onPublish={handlePublish}
      onDownload={handleDownload}
      onBack={()=> navigate("/")}
      onLogout={logout} />

      {/* Main Layout */}
      <div className="flex-1 flex overflow-hidden">
        {/* Left Sidebar */}
        <div className="w-[320px] shrink-0 flex flex-col border-r border-zinc-200 bg-white">
          {/* Sidebar Tabs */}
          <div className="flex border-b border-zinc-100">
            <button onClick={()=> setLeftTab("chat")}
              className={`flex-1 flex items-center justify-center gap-1.5 py-2.5 text-xs font-medium cursor-pointer ${leftTab === "chat" ? "text-zinc-900 border-b-2 border-zinc-900" : "text-zinc-400 hover:text-zinc-700"}`}>
              <MessageSquareIcon size={13} /> Chat
            </button>

            <button onClick={()=> setLeftTab("files")}
              className={`flex-1 flex items-center justify-center gap-1.5 py-2.5 text-xs font-medium cursor-pointer ${ leftTab === "files" ? "text-zinc-900 border-b-2 border-zinc-900" : "text-zinc-400 hover:text-zinc-700" }`}>
              <FolderTreeIcon size={13} /> Files
            </button>
          </div>

          {/* Sidebar Content */}
          <div className="flex-1 overflow-hidden flex flex-col">
            {activeProject.status === "completed" && (
              <div className="px-3 py-2 border-b border-zinc-100 bg-zinc-50 flex items-center gap-2">
                <select
                  value={sectionTarget}
                  onChange={(e) => setSectionTarget(e.target.value)}
                  disabled={chatLoading}
                  className="flex-1 text-xs bg-white border border-zinc-200 rounded-md px-2 py-1 text-zinc-700 outline-none"
                >
                  <option value="Hero">Hero Section</option>
                  <option value="Services">Services / Features</option>
                  <option value="Pricing">Pricing / Menu</option>
                  <option value="About">About / Gallery</option>
                  <option value="Testimonials">Testimonials</option>
                  <option value="Contact">Contact / Hours</option>
                  <option value="Footer">Footer</option>
                </select>
                <button
                  type="button"
                  disabled={chatLoading}
                  onClick={() => handleRegenerateSection(sectionTarget)}
                  className="inline-flex items-center gap-1 px-2.5 py-1 rounded-md bg-zinc-900 text-white text-[11px] font-medium hover:bg-zinc-800 disabled:opacity-40 cursor-pointer shrink-0"
                >
                  <RefreshCwIcon size={11} className={chatLoading ? "animate-spin" : ""} />
                  Regenerate
                </button>
              </div>
            )}
            <div className="flex-1 overflow-hidden">
            {
              leftTab === 'chat' ? (
                <ChatPanel messages={activeProject.messages} onSend={handleChat} loading={chatLoading}/>
              ) : (
                <FileExplorer files={activeProject.files} activeFile={activeFile} onFileSelect={(path)=>{
                  setActiveFile(path);
                  setShowCode(true)
                }}/>
              )
            }
            </div>
          </div>
        </div>

        {/* Preview / Code Area */}
        <div className="flex-1 overflow-hidden">
            {activeProject.status === "needs_clarification" ? (
              <ClarificationPanel
                project={activeProject}
                onResolve={handleResolveClarification}
                loading={chatLoading}
              />
            ) : activeProject.status === "pending" || activeProject.status === "researching" || activeProject.status === "generating" || activeProject.status === "failed" ? (
              <AgentProgressDashboard project={activeProject}/>
            ) : (
              <PreviewPanel project={activeProject} activeFile={activeFile} showCode={showCode}/>
            )}
        </div>
      </div>

      {publishUrl && <PublishModal publishUrl={publishUrl} onClose={()=> setPublishUrl(null)}/>}
    </div>
  )
}

export default BuilderPage