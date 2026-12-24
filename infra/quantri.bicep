// Máy quản trị, kho gói phát hành và các danh tính. Được nentang.bicep gọi.
param khuVuc string
param kichThuocVm string
param khuVucKhach string
param githubSubject string
param khoaSsh string
param nganHangBin string
param nganHangStk string
param nganHangTen string
param hauTo string
param rgKhach string
param lanChay int
@secure()
param matKhauQuanTri string

var the = { ungdung: 'songka' }
var tenDns = 'songka-quantri-${hauTo}'
var fqdn = '${tenDns}.${khuVuc}.cloudapp.azure.com'
var vaiTro = {
  docBlob: '2a2b9908-6ea1-4ae2-8e65-a410df84e7d1'
  ghiBlob: 'ba92f5b4-2d11-453d-a403-e96b0029c9fe'
  dungDanhTinh: 'f1a07417-d97a-45cb-824c-7a7467783830'
  vmContributor: '9980e02c-c2be-4d73-94e8-173b1dc7cf3c'
}

// ---- Kho gói phát hành: riêng tư, chỉ dùng danh tính, không dùng khóa ----
resource kho 'Microsoft.Storage/storageAccounts@2023-05-01' = {
  name: 'songka${uniqueString(resourceGroup().id)}'
  location: khuVuc
  tags: the
  kind: 'StorageV2'
  sku: { name: 'Standard_LRS' }
  properties: { allowBlobPublicAccess: false, allowSharedKeyAccess: false, minimumTlsVersion: 'TLS1_2', supportsHttpsTrafficOnly: true }
}
resource blob 'Microsoft.Storage/storageAccounts/blobServices@2023-05-01' = {
  parent: kho
  name: 'default'
}
resource thungChua 'Microsoft.Storage/storageAccounts/blobServices/containers@2023-05-01' = {
  parent: blob
  name: 'phathanh'
  properties: { publicAccess: 'None' }
}

// ---- Danh tính ----
// Máy khách: chỉ đọc gói phát hành
resource idKhach 'Microsoft.ManagedIdentity/userAssignedIdentities@2023-01-31' = {
  name: 'id-songka-khach'
  location: khuVuc
  tags: the
}
// GitHub Actions: đăng nhập bằng OIDC, không có mật khẩu
resource idGithub 'Microsoft.ManagedIdentity/userAssignedIdentities@2023-01-31' = {
  name: 'id-songka-github'
  location: khuVuc
  tags: the
}
resource lienKetGithub 'Microsoft.ManagedIdentity/userAssignedIdentities/federatedIdentityCredentials@2023-01-31' = {
  parent: idGithub
  name: 'github-production'
  properties: {
    issuer: 'https://token.actions.githubusercontent.com'
    subject: githubSubject
    audiences: ['api://AzureADTokenExchange']
  }
}

// ---- Mạng và máy ----
resource nsg 'Microsoft.Network/networkSecurityGroups@2024-05-01' = {
  name: 'nsg-quantri'
  location: khuVuc
  tags: the
  properties: {
    securityRules: [
      {
        name: 'web'
        properties: {
          priority: 100
          direction: 'Inbound'
          access: 'Allow'
          protocol: 'Tcp'
          sourceAddressPrefix: 'Internet'
          sourcePortRange: '*'
          destinationAddressPrefix: '*'
          destinationPortRanges: ['80', '443']
        }
      }
    ]
  }
}
resource vnet 'Microsoft.Network/virtualNetworks@2024-05-01' = {
  name: 'vnet-quantri'
  location: khuVuc
  tags: the
  properties: {
    addressSpace: { addressPrefixes: ['10.0.0.0/16'] }
    subnets: [{ name: 'web', properties: { addressPrefix: '10.0.1.0/24', networkSecurityGroup: { id: nsg.id } } }]
  }
}
resource ip 'Microsoft.Network/publicIPAddresses@2024-05-01' = {
  name: 'ip-quantri'
  location: khuVuc
  tags: the
  sku: { name: 'Standard' }
  properties: { publicIPAllocationMethod: 'Static', dnsSettings: { domainNameLabel: tenDns } }
}
resource nic 'Microsoft.Network/networkInterfaces@2024-05-01' = {
  name: 'nic-quantri'
  location: khuVuc
  tags: the
  properties: {
    ipConfigurations: [
      {
        name: 'ip'
        properties: { subnet: { id: '${vnet.id}/subnets/web' }, publicIPAddress: { id: ip.id }, privateIPAllocationMethod: 'Dynamic' }
      }
    ]
  }
}
resource vm 'Microsoft.Compute/virtualMachines@2024-07-01' = {
  name: 'vm-quantri'
  location: khuVuc
  tags: the
  identity: { type: 'SystemAssigned' }
  properties: {
    hardwareProfile: { vmSize: kichThuocVm }
    storageProfile: {
      imageReference: { publisher: 'Canonical', offer: 'ubuntu-24_04-lts', sku: 'server', version: 'latest' }
      osDisk: { name: 'dia-quantri', createOption: 'FromImage', diskSizeGB: 32, managedDisk: { storageAccountType: 'StandardSSD_LRS' } }
    }
    osProfile: {
      computerName: 'vm-quantri'
      adminUsername: 'songka'
      linuxConfiguration: {
        disablePasswordAuthentication: true
        ssh: { publicKeys: [{ path: '/home/songka/.ssh/authorized_keys', keyData: khoaSsh }] }
      }
    }
    networkProfile: { networkInterfaces: [{ id: nic.id }] }
  }
}

// ---- Quyền ----
resource quyenKhachDoc 'Microsoft.Authorization/roleAssignments@2022-04-01' = {
  scope: kho
  name: guid(kho.id, 'khach-doc')
  properties: { roleDefinitionId: subscriptionResourceId('Microsoft.Authorization/roleDefinitions', vaiTro.docBlob), principalId: idKhach.properties.principalId, principalType: 'ServicePrincipal' }
}
resource quyenQuanTriDoc 'Microsoft.Authorization/roleAssignments@2022-04-01' = {
  scope: kho
  name: guid(kho.id, 'quantri-doc')
  properties: { roleDefinitionId: subscriptionResourceId('Microsoft.Authorization/roleDefinitions', vaiTro.docBlob), principalId: vm.identity.principalId, principalType: 'ServicePrincipal' }
}
resource quyenGithubGhi 'Microsoft.Authorization/roleAssignments@2022-04-01' = {
  scope: kho
  name: guid(kho.id, 'github-ghi')
  properties: { roleDefinitionId: subscriptionResourceId('Microsoft.Authorization/roleDefinitions', vaiTro.ghiBlob), principalId: idGithub.properties.principalId, principalType: 'ServicePrincipal' }
}
resource quyenGithubVm 'Microsoft.Authorization/roleAssignments@2022-04-01' = {
  scope: vm
  name: guid(vm.id, 'github-chay-lenh')
  properties: { roleDefinitionId: subscriptionResourceId('Microsoft.Authorization/roleDefinitions', vaiTro.vmContributor), principalId: idGithub.properties.principalId, principalType: 'ServicePrincipal' }
}
// Gắn danh tính idKhach vào máy của khách mới
resource quyenGanDanhTinh 'Microsoft.Authorization/roleAssignments@2022-04-01' = {
  scope: idKhach
  name: guid(idKhach.id, 'quantri-gan')
  properties: { roleDefinitionId: subscriptionResourceId('Microsoft.Authorization/roleDefinitions', vaiTro.dungDanhTinh), principalId: vm.identity.principalId, principalType: 'ServicePrincipal' }
}

// ---- Cài đặt máy ----
var bien = {
  FQDN: fqdn
  KHU_VUC: khuVucKhach
  AZ_SUB: subscription().subscriptionId
  AZ_RG: rgKhach
  AZ_HAU_TO: hauTo
  AZ_DANH_TINH_ID: idKhach.id
  AZ_DANH_TINH_CLIENT: idKhach.properties.clientId
  AZ_SSH_KEY: khoaSsh
  PULL_ACCOUNT: kho.name
  NGAN_HANG_BIN: nganHangBin
  NGAN_HANG_STK: nganHangStk
  NGAN_HANG_TEN: nganHangTen
  MAT_KHAU_QUAN_TRI: matKhauQuanTri
  LIB_B64: loadFileAsBase64('../deploy/lib.sh')
  CAPNHAT_B64: loadFileAsBase64('../deploy/capnhat_quantri.sh')
}
// Mỗi giá trị đặt trong nháy đơn, nháy đơn bên trong được thoát
var dongBien = map(items(bien), x => 'export ${x.key}=\'${replace(string(x.value), '\'', '\'\\\'\'')}\'')
var kichBan = '#!/bin/sh\n${join(dongBien, '\n')}\necho \'${loadFileAsBase64('../deploy/caidat_quantri.sh')}\' | base64 -d > /root/caidat_quantri.sh\nexec bash /root/caidat_quantri.sh\n'

resource caiDat 'Microsoft.Compute/virtualMachines/extensions@2024-07-01' = {
  parent: vm
  name: 'caidat'
  location: khuVuc
  properties: {
    publisher: 'Microsoft.Azure.Extensions'
    type: 'CustomScript'
    typeHandlerVersion: '2.1'
    autoUpgradeMinorVersion: true
    settings: { timestamp: lanChay }
    protectedSettings: { script: base64(kichBan) }
  }
}

output diaChi string = 'https://${fqdn}'
output danhTinhVm string = vm.identity.principalId
output githubClientId string = idGithub.properties.clientId
output kho string = kho.name
