// Nền tảng SaaS, tạo một lần ở cấp subscription:
//   rg-songka-quantri : máy quản trị, kho gói phát hành, danh tính
//   rg-songka-khach   : máy web và database của từng khách (web quản trị tự tạo)
targetScope = 'subscription'

@description('Khu vực của máy quản trị')
param khuVuc string = 'malaysiawest'
param kichThuocVm string = 'Standard_B2ats_v2'
@description('Khu vực được phép tạo khách, cách nhau bằng dấu phẩy')
param khuVucKhach string = 'eastasia,indonesiacentral,malaysiawest,uaenorth'
@description('Kho GitHub được phép phát hành, dạng chủ/tên')
param khoGithub string
@description('Subject trong token OIDC của GitHub')
param githubSubject string = 'repo:${khoGithub}:environment:production'
@description('Khóa SSH công khai (Azure bắt buộc có; cổng SSH không mở)')
param khoaSsh string
param nganHangBin string = ''
param nganHangStk string = ''
param nganHangTen string = ''
@secure()
@minLength(12)
@description('Mật khẩu tài khoản "quantri" của web quản trị')
param matKhauQuanTri string
@description('Đổi số này thì script cài đặt chạy lại')
param lanChay int = 1

var the = { ungdung: 'songka' }
var hauTo = take(uniqueString(subscription().id), 6)

resource rgQuanTri 'Microsoft.Resources/resourceGroups@2024-03-01' = {
  name: 'rg-songka-quantri'
  location: khuVuc
  tags: the
}

resource rgKhach 'Microsoft.Resources/resourceGroups@2024-03-01' = {
  name: 'rg-songka-khach'
  location: khuVuc
  tags: the
}

module quanTri 'quantri.bicep' = {
  name: 'quantri'
  scope: rgQuanTri
  params: {
    khuVuc: khuVuc
    kichThuocVm: kichThuocVm
    khuVucKhach: khuVucKhach
    githubSubject: githubSubject
    khoaSsh: khoaSsh
    nganHangBin: nganHangBin
    nganHangStk: nganHangStk
    nganHangTen: nganHangTen
    matKhauQuanTri: matKhauQuanTri
    hauTo: hauTo
    rgKhach: rgKhach.name
    lanChay: lanChay
  }
}

module quyen 'quyen.bicep' = {
  name: 'quyen-khach'
  scope: rgKhach
  params: { danhTinhQuanTri: quanTri.outputs.danhTinhVm }
}

// Xem hạn mức và mức máy nằm ở cấp subscription: vai trò riêng chỉ gồm vài quyền đọc
resource vaiTroHanMuc 'Microsoft.Authorization/roleDefinitions@2022-04-01' = {
  name: guid(subscription().id, 'songka-han-muc')
  properties: {
    roleName: 'Song Ka - Xem han muc'
    description: 'Đọc hạn mức vCPU, danh sách mức máy, mức MySQL và tiến độ thao tác.'
    type: 'CustomRole'
    assignableScopes: [subscription().id]
    permissions: [
      {
        actions: [
          'Microsoft.Compute/skus/read'
          'Microsoft.Compute/locations/usages/read'
          'Microsoft.DBforMySQL/locations/capabilitySets/read'
          // Hỏi tiến độ thao tác: địa chỉ nằm ngoài nhóm tài nguyên của khách
          'Microsoft.Compute/locations/operations/read'
          'Microsoft.DBforMySQL/locations/azureAsyncOperation/read'
          'Microsoft.DBforMySQL/locations/operationResults/read'
        ]
        notActions: []
      }
    ]
  }
}

resource ganHanMuc 'Microsoft.Authorization/roleAssignments@2022-04-01' = {
  name: guid(subscription().id, 'songka-han-muc', 'vm-quantri')
  properties: { roleDefinitionId: vaiTroHanMuc.id, principalId: quanTri.outputs.danhTinhVm, principalType: 'ServicePrincipal' }
}

output diaChiQuanTri string = quanTri.outputs.diaChi
output AZURE_CLIENT_ID string = quanTri.outputs.githubClientId
output AZURE_TENANT_ID string = subscription().tenantId
output AZURE_SUBSCRIPTION_ID string = subscription().subscriptionId
output AZURE_KHO string = quanTri.outputs.kho
